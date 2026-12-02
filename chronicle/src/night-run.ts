/**
 * Nightly summarizer: catalogue story threads oldest-first with Claude (via the
 * `claude` CLI on the user's subscription), one thread per call, one JSON file each.
 *
 *   npx tsx src/night-run.ts                 # run until STOP_AT, a usage limit, or the budget
 *   npx tsx src/night-run.ts --only 1006     # one thread (re-does it), for testing
 *   npx tsx src/night-run.ts --limit 3       # at most 3 threads this run
 *   npx tsx src/night-run.ts --status        # progress so far, no calls
 *
 * Settings (env): CLAUDE_MODEL (haiku), STOP_AT (05:00), NIGHT_BUDGET_USD (none),
 * SUMMARY_DIR (output/summaries). Done threads are skipped, so a run always resumes.
 */
import { spawn } from "node:child_process";
import { mkdir, readFile, writeFile, appendFile, access } from "node:fs/promises";
import { z } from "zod";
import { connect, storyThreads, threadInfo, threadPosts, castFor, formatPost, type CastEntry, type Post, type ThreadRow } from "./mybb.js";

// v2: cast list from bio/PPC threads, setting glossary, speech vs thought, present vs mentioned, aliases.
export const PROMPT_VERSION = 3;
const MODEL = process.env.CLAUDE_MODEL ?? "haiku";
const DIR = process.env.SUMMARY_DIR ?? "output/summaries";
const STOP_AT = process.env.STOP_AT ?? "05:00";
const BUDGET = process.env.NIGHT_BUDGET_USD ? Number(process.env.NIGHT_BUDGET_USD) : Infinity;
const MAX_CHARS = 600_000; // ~150K tokens of posts; bigger threads are set aside for chunking later

const args = process.argv.slice(2);
const flag = (name: string) => {
  const i = args.indexOf(name);
  return i >= 0 ? args[i + 1] : undefined;
};
const log = (msg: string) => console.log(`[${new Date().toLocaleString()}] ${msg}`);
const exists = (p: string) => access(p).then(() => true, () => false);
const outPath = (tid: number) => `${DIR}/thread-${tid}.json`;
/** Done = summarized with the current prompt version; older versions get redone. */
async function isDone(tid: number): Promise<boolean> {
  try {
    return JSON.parse(await readFile(outPath(tid), "utf8")).prompt_version === PROMPT_VERSION;
  } catch {
    return false;
  }
}

// ---------- the prompt ----------

const RULES = `You catalogue in-character posts from a long-running play-by-post roleplay forum.
Your output is a factual record for readers catching up, not a retelling.
- Report only what the posts state. Do not infer motives, add feelings, or fill gaps.
- Plain, neutral language. No prose flourishes or narrative voice.
- The account name is the player's account. Players often write as other characters too
  (NPCs or player-played characters), so the character written in a post can differ from the account.
  Use character names, not account names, when describing what happens.
- Only text inside quotation marks is spoken aloud. Everything outside quotes is narration: a character's
  thoughts, feelings or observations. Keep the difference in beats: "Nox tells Thalia he was once Atharim" versus
  "Nox thinks of himself as Atharim". Never report a thought as something a character said.
- _underscored text_ is italics, usually a character's private thoughts.
- Ignore out-of-character notes (e.g. bracketed player notes, "continued in ..." lines) in beats and events.
- If something is unclear (who did what, what was meant), say it is unclear rather than guessing.
- Fields that hold names contain ONLY character names (e.g. "Yesenia", "Nox"), never sentences or descriptions.`;

function castText(cast: CastEntry[]): string {
  return cast
    .map((c) => {
      const main = c.main.length ? c.main.join("; ") : "(no bio on file)";
      const ppcs = c.ppcs.length ? `; their other characters (PPCs/NPCs): ${c.ppcs.join("; ")}` : "";
      return `- account "${c.account}": main character ${main}${ppcs}`;
    })
    .join("\n");
}

function buildPrompt(t: ThreadRow, posts: Post[], cast: CastEntry[], glossary: string): string {
  const n = posts.length;
  const lo = Math.max(1, Math.round(n / 4));
  const hi = Math.max(lo, Math.round(n / 2.5));
  return `${RULES}

Setting glossary:
<glossary>
${glossary.trim()}
</glossary>

Registered characters of the accounts posting in this thread (from their bio and PPC threads). Use these full
names to recognise a character under a first name, surname, nickname or alias (e.g. a surname alone may mean the
main character). Players may also write unregistered NPCs.
<cast>
${castText(cast)}
</cast>

Thread: "${t.subject}" (forum: ${t.forum}), ${n} posts.

<thread>
${posts.map(formatPost).join("\n\n")}
</thread>

Catalogue this thread. Return ONLY a JSON object, no other text, in this shape:
{
  "beats": [{ "n": 1, "beat": "...", "written_as": ["..."], "present": ["..."], "mentioned": ["..."] }],
  "events": [{ "event": "...", "posts": [3, 5] }],
  "mentioned_characters": [{ "name": "...", "context": "..." }],
  "interactions": [{ "characters": ["...", "..."], "what": "...", "posts": [3, 4] }],
  "aliases": [{ "name": "...", "also_called": ["..."] }]
}

Name each character consistently throughout, using the name the thread mostly uses for them.

beats: exactly one per post, n = 1..${n} in order. Write each beat from that post's text:
- beat: One or two factual sentences: what happens in this post.
- written_as: name(s) of the character(s) the poster wrote this post as. Names only.
- present: names of characters physically in the scene, including NPCs and PPCs (staff, drivers, performers,
  hosts). Names only.
- mentioned: names of individual characters referred to but not in the scene. Names only.

events: the major events of this thread in order, each citing the post numbers where it happens. Cover every
development that matters to the story: significant arrivals and departures, performances or actions that others
react to, revelations and information shared, injuries, collapses or uses of power, messages received, threats,
agreements, invitations, anyone secretly watching or listening, and objects taken, stolen, given, lost or
destroyed (say whose they were: "Jaxen pockets Hood's zippo"), even when the post only implies it. Skip atmosphere, small talk and routine
actions. Expect roughly ${lo} to ${hi} events; fewer if little happens. Each event once; combine posts that are
part of the same development into one event.

mentioned_characters: individual characters who are talked or thought about but are NOT present in the scene at
any point in this thread. Anyone listed in any beat's "present" or "written_as" must not appear here, under any of
their names. Drop groups, organizations, nations, places, businesses, kinds of creature, real-world people
(musicians, actors, etc.), and gods or mythological figures named in passing. A title that refers to one specific
person (see the glossary) counts as an individual. Merge duplicates (first name, surname, full name or alias of the
same person). context: one short factual line on how they come up.

interactions: every pair of characters who interact on scene in this thread, however briefly: talking, fighting,
trading, helping, passing each other ("Jaxen and Hood meet in passing"). One entry per pair, the two names in
"characters", "what" one short factual line on what passes between them (who they are to each other if the posts
say so), "posts" where it happens. Include NPCs and PPCs. Not characters who are only mentioned or thought about.

aliases: every character in this thread who is called by more than one name (first name, surname, full name,
nickname, stage name, title), with the name you used as "name" and the others in "also_called". Use the cast list
and glossary. Omit characters with only one name.`;
}

// ---------- validation ----------

const ResultSchema = z.object({
  beats: z.array(
    z.object({
      n: z.number().int(),
      beat: z.string().min(1),
      written_as: z.array(z.string()),
      present: z.array(z.string()),
      mentioned: z.array(z.string()),
    }),
  ),
  events: z.array(z.object({ event: z.string().min(1), posts: z.array(z.number().int()) })),
  mentioned_characters: z.array(z.object({ name: z.string().min(1), context: z.string() })),
  interactions: z
    .array(z.object({ characters: z.array(z.string()).min(2), what: z.string(), posts: z.array(z.number().int()) }))
    .default([]),
  aliases: z.array(z.object({ name: z.string().min(1), also_called: z.array(z.string()) })).default([]),
});
type Result = z.infer<typeof ResultSchema>;

function parseResult(text: string, postCount: number): { result?: Result; error?: string } {
  const start = text.indexOf("{");
  const end = text.lastIndexOf("}");
  if (start < 0 || end < start) return { error: "no JSON object in the answer" };
  let parsed: Result;
  try {
    parsed = ResultSchema.parse(JSON.parse(text.slice(start, end + 1)));
  } catch (e) {
    return { error: `invalid JSON: ${(e as Error).message.slice(0, 200)}` };
  }
  const nums = parsed.beats.map((b) => b.n);
  const missing = Array.from({ length: postCount }, (_, i) => i + 1).filter((n) => !nums.includes(n));
  if (missing.length) return { error: `missing beats for posts ${missing.slice(0, 20).join(", ")}` };
  if (parsed.beats.length !== postCount) return { error: `${parsed.beats.length} beats for ${postCount} posts` };
  const badRefs = parsed.events.flatMap((e) => e.posts).filter((p) => p < 1 || p > postCount);
  if (badRefs.length) return { error: `events cite posts that don't exist: ${badRefs.join(", ")}` };
  // Interactions are a by-product: drop stray post numbers and self-pairs rather than fail the thread.
  parsed.interactions = parsed.interactions
    .map((i) => ({ ...i, characters: [...new Set(i.characters)], posts: i.posts.filter((p) => p >= 1 && p <= postCount) }))
    .filter((i) => i.characters.length >= 2);
  return { result: parsed };
}

// ---------- calling Claude ----------

interface CliResult {
  is_error?: boolean;
  subtype?: string;
  result?: string;
  total_cost_usd?: number;
  duration_ms?: number;
  usage?: { input_tokens?: number; output_tokens?: number; cache_read_input_tokens?: number; cache_creation_input_tokens?: number };
}

function callClaude(prompt: string): Promise<{ raw: string; parsed?: CliResult; exitCode: number }> {
  return new Promise((resolve) => {
    const child = spawn(
      "claude",
      ["-p", "--model", MODEL, "--tools", "", "--strict-mcp-config", "--no-session-persistence", "--output-format", "json"],
      { stdio: ["pipe", "pipe", "pipe"] },
    );
    let out = "";
    let err = "";
    child.stdout.on("data", (d) => (out += d));
    child.stderr.on("data", (d) => (err += d));
    child.on("close", (code) => {
      let parsed: CliResult | undefined;
      try {
        parsed = JSON.parse(out);
      } catch {
        /* not JSON: an error message */
      }
      resolve({ raw: out + err, parsed, exitCode: code ?? 1 });
    });
    child.stdin.end(prompt);
  });
}

const isUsageLimit = (s: string) => /usage limit|limit reached|rate limit|out of (extra )?usage|5-hour limit|weekly limit/i.test(s);

// ---------- per-night record ----------

const NIGHTS_HEADER = "started,ended,minutes,threads,posts,usd_equivalent,stop_reason\n";
async function recordNight(started: Date, threads: number, posts: number, usd: number, reason: string) {
  const file = `${DIR}/nights.csv`;
  if (!(await exists(file))) await writeFile(file, NIGHTS_HEADER);
  const ended = new Date();
  const minutes = ((ended.getTime() - started.getTime()) / 60000).toFixed(1);
  await appendFile(file, [started.toISOString(), ended.toISOString(), minutes, threads, posts, usd.toFixed(4), reason].join(",") + "\n");
  log(`Run finished (${reason}): ${threads} threads, ${posts} posts, ${minutes} min, usage-equivalent $${usd.toFixed(2)}.`);
}

// ---------- main ----------

function deadline(): Date {
  const [h, m] = STOP_AT.split(":").map(Number);
  const d = new Date();
  d.setHours(h, m, 0, 0);
  if (d <= new Date()) d.setDate(d.getDate() + 1);
  return d;
}

async function main() {
  await mkdir(`${DIR}/failed`, { recursive: true });
  const db = await connect();
  const only = flag("--only");
  const limit = flag("--limit") ? Number(flag("--limit")) : Infinity;

  let queue: ThreadRow[];
  if (only) {
    const t = await threadInfo(db, Number(only));
    if (!t) throw new Error(`Thread ${only} not found`);
    queue = [t];
  } else {
    queue = [];
    for (const t of await storyThreads(db)) if (!(await isDone(t.tid))) queue.push(t);
  }

  if (args.includes("--status")) {
    const all = await storyThreads(db);
    const done = all.length - queue.length;
    log(`${done} of ${all.length} story threads done; ${queue.length} to go. Next: ${queue[0] ? `${queue[0].tid} "${queue[0].subject}"` : "none"}`);
    await db.end();
    return;
  }

  // Hand-written corrections first (they win), then the list generated from the wiki.
  const glossary = [
    await readFile(process.env.GLOSSARY ?? "glossary.md", "utf8"),
    await readFile("glossary-wiki.md", "utf8").catch(() => ""),
  ].join("\n\n");
  const stopAt = deadline();
  log(`Run starting: ${queue.length} threads queued, model ${MODEL}, stop at ${stopAt.toLocaleString()}` +
    (BUDGET < Infinity ? `, budget $${BUDGET} (usage-equivalent)` : ""));
  const runStarted = new Date();
  let spent = 0;
  let doneCount = 0;
  let postCount = 0;
  let reason = "queue empty";

  for (const t of queue) {
    if (doneCount >= limit) { reason = `limit ${limit}`; break; }
    if (new Date() >= stopAt) { reason = `stop time ${STOP_AT}`; break; }
    if (spent >= BUDGET) { reason = `budget $${BUDGET}`; break; }

    const posts = await threadPosts(db, t.tid);
    const chars = posts.reduce((s, p) => s + p.clean.length, 0);
    if (chars > MAX_CHARS) {
      log(`Thread ${t.tid} "${t.subject}" is too big for one call (${posts.length} posts, ${chars} chars); set aside.`);
      await appendFile(`${DIR}/too-big.txt`, `${t.tid}\t${posts.length}\t${chars}\t${t.subject}\n`);
      await writeFile(`${DIR}/failed/thread-${t.tid}.txt`, "too big for one call; needs chunking");
      continue;
    }

    const prompt = buildPrompt(t, posts, await castFor(db, posts), glossary);
    let saved = false;
    for (let attempt = 1; attempt <= 2 && !saved; attempt++) {
      const started = Date.now();
      const { raw, parsed, exitCode } = await callClaude(prompt);
      const text = parsed?.result ?? "";
      if (!parsed || parsed.is_error || exitCode !== 0) {
        if (isUsageLimit(raw)) {
          log(`Usage limit reached: ${raw.trim().slice(0, 200)}`);
          await recordNight(runStarted, doneCount, postCount, spent, "usage limit");
          await db.end();
          return;
        }
        log(`Thread ${t.tid}: call failed (attempt ${attempt}): ${raw.trim().slice(0, 200)}`);
        continue;
      }
      spent += parsed.total_cost_usd ?? 0;
      const { result, error } = parseResult(text, posts.length);
      const secs = ((Date.now() - started) / 1000).toFixed(0);
      const u = parsed.usage ?? {};
      if (!result) {
        log(`Thread ${t.tid}: ${error} (attempt ${attempt}, ${secs}s)`);
        await writeFile(`${DIR}/failed/thread-${t.tid}.txt`, `${error}\n\n${text}`);
        continue;
      }
      await writeFile(
        outPath(t.tid),
        JSON.stringify(
          {
            tid: t.tid,
            subject: t.subject,
            fid: t.fid,
            forum: t.forum,
            started: new Date(t.dateline * 1000).toISOString(),
            model: MODEL,
            prompt_version: PROMPT_VERSION,
            generated_at: new Date().toISOString(),
            posts: posts.map(({ n, pid, uid, username, dateline }) => ({ n, pid, uid, username, dateline })),
            cast: await castFor(db, posts),
            ...result,
          },
          null,
          2,
        ),
      );
      if (!(await exists(`${DIR}/progress.csv`)))
        await writeFile(`${DIR}/progress.csv`, "finished,tid,posts,seconds,input_tokens,cache_read,cache_write,output_tokens,usd_equivalent\n");
      await appendFile(
        `${DIR}/progress.csv`,
        [new Date().toISOString(), t.tid, posts.length, secs, u.input_tokens ?? 0, u.cache_read_input_tokens ?? 0,
          u.cache_creation_input_tokens ?? 0, u.output_tokens ?? 0, (parsed.total_cost_usd ?? 0).toFixed(4)].join(",") + "\n",
      );
      log(`Thread ${t.tid} "${t.subject}": ${posts.length} posts, ${result.events.length} events, ${secs}s`);
      saved = true;
      doneCount++;
      postCount += posts.length;
    }
  }
  await recordNight(runStarted, doneCount, postCount, spent, only ? `single thread ${only}` : reason);
  await db.end();
}

await main();
