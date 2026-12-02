/**
 * Summarize one MyBB thread with a local model (LM Studio, OpenAI-compatible API):
 * participants, mentioned characters, major events, and a one-line beat per post.
 *
 *   npx tsx src/summarize-thread.ts 1006
 *
 * Pass 1 reads the thread in chunks of posts and writes one beat per post.
 * Pass 2 reads all the beats and writes the major-events list.
 * Chunk results are cached in output/cache/, so a rerun resumes where it stopped.
 * Writes output/thread-<tid>.json and output/thread-<tid>.md.
 */
import "dotenv/config";
import { writeFile, readFile, mkdir } from "node:fs/promises";
import mysql from "mysql2/promise";
import OpenAI from "openai";
import { Agent, fetch as undiciFetch } from "undici";
import { z } from "zod";

const MODEL = process.env.LLM_MODEL ?? "google/gemma-4-26b-a4b";
const BASE_URL = process.env.LLM_BASE_URL ?? "http://localhost:1234/v1";
const CHUNK_MAX_POSTS = 10;
const CHUNK_MAX_CHARS = 30_000; // ~8K tokens of posts per call
const OUT = process.env.OUT_DIR ?? "output"; // separate folders let model runs be compared
const FORUM_URL = process.env.FORUM_URL ?? "https://thefirstage.org";

const tid = Number(process.argv[2]);
if (!Number.isInteger(tid)) {
  console.error("Usage: npx tsx src/summarize-thread.ts <thread id>");
  process.exit(1);
}
const prefix = process.env.MYBB_TABLE_PREFIX ?? "mybb_";
const log = (msg: string) => console.error(`[${new Date().toLocaleTimeString()}] ${msg}`);

// ---------- 1. Read the thread ----------

interface PostRow {
  pid: number;
  username: string;
  dateline: number;
  message: string;
}

const db = await mysql.createConnection({
  host: process.env.DB_HOST,
  port: Number(process.env.DB_PORT ?? 3306),
  user: process.env.DB_USERNAME,
  password: process.env.DB_PASSWORD,
  database: process.env.MYBB_DB_DATABASE,
  charset: "utf8mb4",
});
const [threads] = await db.query<mysql.RowDataPacket[]>(
  `SELECT t.subject, f.name AS forum FROM ${prefix}threads t
   JOIN ${prefix}forums f ON f.fid = t.fid WHERE t.tid = ?`,
  [tid],
);
if (threads.length === 0) throw new Error(`Thread ${tid} not found`);
const { subject, forum } = threads[0] as { subject: string; forum: string };
const [rows] = await db.query<mysql.RowDataPacket[]>(
  `SELECT pid, username, dateline, message FROM ${prefix}posts
   WHERE tid = ? AND visible = 1 ORDER BY dateline, pid`,
  [tid],
);
await db.end();
const posts = rows as PostRow[];

// ---------- 2. Clean BBCode ----------

function cleanBBCode(text: string): string {
  return text
    .replace(/\[quote[^\]]*\][\s\S]*?\[\/quote\]/gi, "") // quoted earlier posts
    .replace(/\[img[^\]]*\][\s\S]*?\[\/img\]/gi, "")
    .replace(/\[url=[^\]]*\]([\s\S]*?)\[\/url\]/gi, "$1")
    .replace(/\[\/?i\]/gi, "_") // italics often mark thoughts; keep the signal
    .replace(/\[hr\]/gi, "\n")
    .replace(/\[\/?[a-z*]+(=[^\]]*)?\]/gi, "") // all other tags: keep inner text
    .replace(/&quot;/g, '"')
    .replace(/&amp;/g, "&")
    .replace(/\n{3,}/g, "\n\n")
    .trim();
}

const isoDate = (unix: number) => new Date(unix * 1000).toISOString().slice(0, 10);
const formatPost = (p: PostRow, n: number) =>
  `<post n="${n}" account="${p.username}" date="${isoDate(p.dateline)}">\n${cleanBBCode(p.message)}\n</post>`;

// Split into chunks by post count and size.
const chunks: number[][] = []; // lists of post numbers (1-based)
let current: number[] = [];
let size = 0;
posts.forEach((p, i) => {
  const len = cleanBBCode(p.message).length;
  if (current.length && (current.length >= CHUNK_MAX_POSTS || size + len > CHUNK_MAX_CHARS)) {
    chunks.push(current);
    current = [];
    size = 0;
  }
  current.push(i + 1);
  size += len;
});
if (current.length) chunks.push(current);

// ---------- 3. Model calls ----------

// A local model can take many minutes before it sends the first byte; Node's default
// fetch gives up after 5 minutes waiting for headers, so raise that to match the timeout.
const TIMEOUT_MS = 60 * 60_000;
const client = new OpenAI({
  baseURL: BASE_URL,
  apiKey: "lm-studio",
  timeout: TIMEOUT_MS,
  maxRetries: 1,
  fetch: undiciFetch as never, // must pair the dispatcher with the same undici version
  fetchOptions: { dispatcher: new Agent({ headersTimeout: TIMEOUT_MS, bodyTimeout: TIMEOUT_MS }) } as never,
});

async function askJSON<T extends z.ZodTypeAny>(
  schema: T,
  name: string,
  system: string,
  user: string,
  think = true,
): Promise<z.infer<T>> {
  for (let attempt = 1; attempt <= 3; attempt++) {
    const res = await client.chat.completions.create({
      model: MODEL,
      temperature: 0.2,
      max_tokens: 16000,
      // "none" skips Gemma's hidden reasoning: ~5x faster for straightforward extraction.
      ...(think ? {} : { reasoning_effort: "none" as never }),
      messages: [
        { role: "system", content: system },
        { role: "user", content: user },
      ],
      response_format: {
        type: "json_schema",
        json_schema: { name, strict: true, schema: z.toJSONSchema(schema) as Record<string, unknown> },
      },
    });
    const text = res.choices[0]?.message?.content ?? "";
    if (process.env.DEBUG_RAW) {
      await mkdir(`${OUT}/debug`, { recursive: true });
      const msg = res.choices[0]?.message as unknown as Record<string, unknown>;
      await writeFile(
        `${OUT}/debug/${name}-${Date.now()}.json`,
        JSON.stringify({ finish: res.choices[0]?.finish_reason, usage: res.usage, reasoning: msg?.reasoning_content ?? msg?.reasoning, content: text }, null, 2),
      );
    }
    try {
      return schema.parse(JSON.parse(text));
    } catch (err) {
      log(`  ${name}: bad JSON on attempt ${attempt} (${(err as Error).message.slice(0, 120)})`);
    }
  }
  throw new Error(`${name}: no valid JSON after 3 attempts`);
}

// Plain-text call for list-style output. Small models can get stuck repeating themselves
// inside a forced JSON format; free text with a hard length cap avoids that.
async function askText(name: string, system: string, user: string, maxTokens: number, think = true) {
  for (let attempt = 1; attempt <= 3; attempt++) {
    const res = await client.chat.completions.create({
      model: MODEL,
      temperature: 0.3,
      frequency_penalty: 0.2,
      max_tokens: maxTokens,
      ...(think ? {} : { reasoning_effort: "none" as never }),
      messages: [
        { role: "system", content: system },
        { role: "user", content: user },
      ],
    });
    const text = res.choices[0]?.message?.content ?? "";
    if (process.env.DEBUG_RAW) {
      await mkdir(`${OUT}/debug`, { recursive: true });
      await writeFile(`${OUT}/debug/${name}-${Date.now()}.txt`, `finish=${res.choices[0]?.finish_reason}\n\n${text}`);
    }
    if (res.choices[0]?.finish_reason === "length") {
      log(`  ${name}: hit the length cap on attempt ${attempt} (likely looping); retrying`);
      continue;
    }
    return text;
  }
  throw new Error(`${name}: no complete answer after 3 attempts`);
}

// "3, 5, 7-9" or "#3, #5" -> [3, 5, 7, 8, 9]
function parsePostRefs(refs: string): number[] {
  const out: number[] = [];
  for (const part of refs.replace(/#/g, "").split(/[,;]|\band\b/)) {
    const m = part.trim().match(/^(\d+)\s*[-\u2013]\s*(\d+)$/);
    if (m) for (let n = +m[1]; n <= +m[2] && n - +m[1] < 50; n++) out.push(n);
    else if (/^\d+$/.test(part.trim())) out.push(+part.trim());
  }
  return out;
}

const RULES = `You catalogue in-character posts from a long-running play-by-post roleplay forum.
Your output is a factual record for readers catching up, not a retelling.
- Report only what the posts state. Do not infer motives, add feelings, or fill gaps.
- Plain, neutral language. No prose flourishes or narrative voice.
- The account name is the player's account; the character written in a post can differ from it.
  Use character names, not account names, when describing what happens.
- _underscored text_ is italics, often a character's private thoughts.
- If something is unclear (who did what, what was meant), say it is unclear rather than guessing.
- Fields that hold names contain ONLY character names (e.g. "Yesenia", "Nox"), never sentences or descriptions.`;

// Pass 1: beats per chunk
const BeatsSchema = z.object({
  beats: z.array(
    z.object({
      n: z.number().int(),
      beat: z.string().describe("One or two factual sentences: what happens in this post"),
      written_as: z
        .array(z.string())
        .describe('Name(s) of the character(s) the poster wrote this post as. Names only, e.g. ["Yesenia"]'),
      present: z.array(z.string()).describe("Names of characters physically in the scene. Names only"),
      mentioned: z
        .array(z.string())
        .describe("Names of individual characters referred to but not in the scene. Names only"),
    }),
  ),
});
type Beat = z.infer<typeof BeatsSchema>["beats"][number];

const isName = (s: string) =>
  s.trim().length > 0 && s.trim().split(/\s+/).length <= 4 && !/[.!?;:\[\]{}"(),0-9]/.test(s);
const cleanNames = (xs: string[]) => [...new Set(xs.map((x) => x.trim()).filter(isName))];
// Keep every beat that has a summary. Name lists are cleaned; an empty written_as is
// filled in later from what the same account wrote as elsewhere in the thread.
function sanitize(b: Beat): Beat | null {
  if (!b.beat?.trim()) return null;
  return {
    ...b,
    written_as: cleanNames(b.written_as),
    present: cleanNames(b.present),
    mentioned: cleanNames(b.mentioned),
  };
}

await mkdir(`${OUT}/cache`, { recursive: true });
const cachePath = (i: number) => `${OUT}/cache/thread-${tid}-chunk-${i + 1}.json`;

log(`Thread ${tid}: "${subject}" (${forum}), ${posts.length} posts in ${chunks.length} chunks. Model: ${MODEL}`);
const started = Date.now();
const beats: Beat[] = [];

for (const [i, nums] of chunks.entries()) {
  let chunkBeats: Beat[] | undefined;
  try {
    chunkBeats = JSON.parse(await readFile(cachePath(i), "utf8"));
    log(`Chunk ${i + 1}/${chunks.length} (posts ${nums[0]}-${nums.at(-1)}): cached`);
  } catch {
    /* not cached */
  }

  if (!chunkBeats) {
    const t0 = Date.now();
    const known = [...new Set(beats.flatMap((b) => [...b.written_as, ...b.present]))];
    const recent = beats.slice(-4).map((b) => `#${b.n}: ${b.beat}`).join("\n");
    let todo = nums;
    chunkBeats = [];
    // Ask for the chunk, then re-ask only for any posts the model skipped.
    for (let tries = 0; tries < 3 && todo.length; tries++) {
      const user =
        `Thread: "${subject}" (forum: ${forum}).\n\n` +
        (known.length ? `Characters already seen in this thread: ${known.join(", ")}\n\n` : "") +
        (recent ? `Previous posts, for context only:\n${recent}\n\n` : "") +
        `Posts to catalogue:\n\n${todo.map((n) => formatPost(posts[n - 1], n)).join("\n\n")}\n\n` +
        `Return exactly one beat for each of these post numbers: ${todo.join(", ")}.`;
      const got = await askJSON(BeatsSchema, "post_beats", RULES, user, false);
      // The model sometimes numbers a chunk's posts 1..k instead of using the n attribute.
      // If none of its numbers match but the count does, map the beats by position.
      if (got.beats.length === todo.length && !got.beats.some((b) => todo.includes(b.n))) {
        log(`  model numbered posts ${got.beats.map((b) => b.n).join(",")}; mapping by position`);
        got.beats.forEach((b, k) => (b.n = todo[k]));
      }
      for (const raw of got.beats) {
        if (!sanitize(raw)) log(`  rejected #${raw.n}: empty beat`);
        const b = sanitize(raw);
        if (b && todo.includes(b.n) && !chunkBeats.some((x) => x.n === b.n)) chunkBeats.push(b);
      }
      todo = nums.filter((n) => !chunkBeats!.some((b) => b.n === n));
      if (todo.length) log(`  missing beats for posts ${todo.join(", ")}; asking again`);
    }
    chunkBeats.sort((a, b) => a.n - b.n);
    await writeFile(cachePath(i), JSON.stringify(chunkBeats, null, 2));
    log(`Chunk ${i + 1}/${chunks.length} (posts ${nums[0]}-${nums.at(-1)}): ${((Date.now() - t0) / 1000).toFixed(0)}s`);
  }
  beats.push(...chunkBeats);
}

// Fill empty or implausible written_as: prefer a character this account wrote as in other
// posts who is in the scene; otherwise fall back to the account name.
{
  const byAccount = new Map<string, Map<string, number>>();
  for (const b of beats) {
    const acct = posts[b.n - 1].username;
    const m = byAccount.get(acct) ?? new Map<string, number>();
    for (const w of b.written_as) m.set(w, (m.get(w) ?? 0) + 1);
    byAccount.set(acct, m);
  }
  let filled = 0;
  for (const b of beats) {
    if (b.written_as.length) continue;
    const acct = posts[b.n - 1].username;
    const known = [...(byAccount.get(acct) ?? new Map()).entries()].sort((x, y) => y[1] - x[1]).map(([w]) => w);
    const inScene = known.find((k) => b.present.some((p) => p.toLowerCase() === k.toLowerCase()));
    b.written_as = [inScene ?? known[0] ?? acct];
    filled++;
  }
  if (filled) log(`Filled in written_as for ${filled} posts from the account's other posts`);
}

// Pass 2: major events from the beats
type Summary = {
  events: { event: string; posts: number[] }[];
  mentioned_characters: { name: string; context: string }[];
};
// Participants: accounts and the characters they wrote as. Mentioned: named but never present.
const accounts = [...new Set(posts.map((p) => p.username))];
// An account's characters: names it wrote as, minus any name that is clearly another
// account's main character (the model sometimes lists everyone in the scene as written_as).
const countsFor = (account: string) => {
  const m = new Map<string, number>();
  for (const b of beats) if (posts[b.n - 1]?.username === account) for (const w of b.written_as) m.set(w, (m.get(w) ?? 0) + 1);
  return m;
};
const mainCharacter = new Map<string, string>(); // lowercased name -> account whose main character it is
for (const account of accounts) {
  const top = [...countsFor(account).entries()].sort((x, y) => y[1] - x[1])[0];
  if (top) mainCharacter.set(top[0].toLowerCase(), account);
}
const participants = accounts.map((account) => ({
  account,
  posts: posts.filter((p) => p.username === account).length,
  characters: [...countsFor(account).entries()]
    .sort((x, y) => y[1] - x[1])
    .map(([w]) => w)
    .filter((w) => (mainCharacter.get(w.toLowerCase()) ?? account) === account),
}));
const onSceneNames = beats.flatMap((b) => [...b.present, ...b.written_as]).map((s) => s.toLowerCase());
const onSceneTokens = new Set(onSceneNames.flatMap((s) => s.split(/\s+/)).filter((t) => t.length >= 3));
const isOnScene = (name: string) =>
  onSceneNames.includes(name.toLowerCase()) ||
  name.toLowerCase().split(/\s+/).every((t) => onSceneTokens.has(t));
const candidateMentions = [...new Set(beats.flatMap((b) => b.mentioned).filter((m) => !isOnScene(m)))];

log(`Writing major events from ${beats.length} beats...`);
const t1 = Date.now();
const eventsText = await askText(
  "thread_events",
  RULES,
  `Thread: "${subject}" (forum: ${forum}).\n\nPost-by-post beats:\n` +
    beats.map((b) => `#${b.n} [${b.written_as.join(", ")}]: ${b.beat}`).join("\n") +
    `\n\nWrite two lists.\n\n` +
    `EVENTS: the major events of this thread in order. Cover every development that matters to the story: ` +
    `significant arrivals and departures, performances or actions that others react to, revelations and ` +
    `information shared, injuries, collapses or uses of power, messages received, threats, agreements, ` +
    `invitations, and anyone secretly watching or listening. Skip atmosphere, small talk and routine actions. ` +
    `For a thread of ${beats.length} posts expect roughly ${Math.round(beats.length / 4)} to ` +
    `${Math.round(beats.length / 2.5)} events; fewer if little happens. Each event once; never repeat a line.\n\n` +
    `MENTIONED: from these candidates (named in posts but not seen in the scene): ` +
    `${candidateMentions.join(", ") || "(none)"}. Keep only individual people or creatures. Drop groups, ` +
    `organizations, nations, places, businesses, and gods or mythological figures named in passing. ` +
    `Merge duplicates (a first name and full name of the same person).\n\n` +
    `Use exactly this format and nothing else:\n` +
    `EVENTS:\n- <one factual sentence> (posts 3, 5)\n- ...\n\nMENTIONED:\n- <Name>: <one short line on how they come up>\n- ...`,
  6000,
  process.env.EVENTS_THINK === "1", // hidden thinking can eat the whole token budget; off by default
);

const summary: Summary = { events: [], mentioned_characters: [] };
let section: "events" | "mentioned" | null = null;
for (const line of eventsText.split("\n")) {
  const t = line.trim();
  if (/^\**EVENTS\**:?\**$/i.test(t)) { section = "events"; continue; }
  if (/^\**MENTIONED\**:?\**$/i.test(t)) { section = "mentioned"; continue; }
  const item = t.match(/^[-*\u2022]\s+(.*)$/)?.[1];
  if (!item || !section) continue;
  if (section === "events") {
    const m = item.match(/^(.*?)\s*\((?:posts?|#)?\s*([#\d][#\d,;\s\u2013-]*(?:and\s*#?\d+)?)\)\.?$/i);
    const event = (m ? m[1] : item).trim();
    if (event && !summary.events.some((e) => e.event === event)) {
      summary.events.push({ event, posts: m ? parsePostRefs(m[2]) : [] });
    }
  } else {
    const m = item.match(/^\**([^:*]+?)\**\s*:\s*(.+)$/);
    if (m && isName(m[1])) summary.mentioned_characters.push({ name: m[1].trim(), context: m[2].trim() });
  }
}
log(`Events: ${((Date.now() - t1) / 1000).toFixed(0)}s`);

// ---------- 4. Write output ----------

const missing = posts.map((_, i) => i + 1).filter((n) => !beats.some((b) => b.n === n));
const postLink = (n: number) => {
  const p = posts[n - 1];
  return p ? `[#${n}](${FORUM_URL}/showthread.php?pid=${p.pid}#pid${p.pid})` : `#${n}`;
};

const md = [
  `# ${subject}`,
  ``,
  `${forum} · ${posts.length} posts · ${isoDate(posts[0].dateline)} to ${isoDate(posts.at(-1)!.dateline)}`,
  ``,
  `## Participants`,
  ...participants.map(
    (p) => `- **${p.characters.join(", ") || "(unclear)"}** (account: ${p.account}, ${p.posts} posts)`,
  ),
  ``,
  `## Mentioned characters`,
  ...(summary.mentioned_characters.length
    ? summary.mentioned_characters.map((m) => `- **${m.name}**: ${m.context}`)
    : ["- (none)"]),
  ``,
  `## Major events`,
  ...summary.events.map((e) => `- ${e.event}${e.posts.length ? ` (${e.posts.map(postLink).join(", ")})` : ""}`),
  ``,
  `## Post-by-post beats`,
  ...beats.map((b) => `- ${postLink(b.n)} **${b.written_as.join(", ")}**: ${b.beat}`),
  ``,
].join("\n");

await writeFile(
  `${OUT}/thread-${tid}.json`,
  JSON.stringify({ tid, subject, forum, model: MODEL, participants, ...summary, beats }, null, 2),
);
await writeFile(`${OUT}/thread-${tid}.md`, md);
log(
  `Done in ${((Date.now() - started) / 60000).toFixed(1)} min. Beats: ${beats.length}/${posts.length}` +
    (missing.length ? ` (MISSING: ${missing.join(", ")})` : " (all posts covered)"),
);
log(`Wrote output/thread-${tid}.md and output/thread-${tid}.json`);
