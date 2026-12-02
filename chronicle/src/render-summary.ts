/**
 * Render a thread summary JSON (from night-run.ts) as readable Markdown.
 *   npx tsx src/render-summary.ts 1006      -> output/summaries/thread-1006.md
 */
const DIR = process.env.SUMMARY_DIR ?? "output/summaries";
const FORUM_URL = process.env.FORUM_URL ?? "https://thefirstage.org/forums";
import { readFile, writeFile } from "node:fs/promises";

interface Summary {
  tid: number;
  subject: string;
  forum: string;
  model: string;
  generated_at: string;
  posts: { n: number; pid: number; username: string; dateline: number }[];
  beats: { n: number; beat: string; written_as: string[]; present: string[]; mentioned: string[] }[];
  events: { event: string; posts: number[] }[];
  mentioned_characters: { name: string; context: string }[];
  aliases?: { name: string; also_called: string[] }[];
}

const tid = Number(process.argv[2]);
const s: Summary = JSON.parse(await readFile(`${DIR}/thread-${tid}.json`, "utf8"));
const date = (u: number) => new Date(u * 1000).toISOString().slice(0, 10);
const link = (n: number) => {
  const p = s.posts[n - 1];
  return p ? `[#${n}](${FORUM_URL}/showthread.php?pid=${p.pid}#pid${p.pid})` : `#${n}`;
};

// Participants: each account, how many posts, and every character it wrote as (most often first).
const accounts = [...new Set(s.posts.map((p) => p.username))];
const participants = accounts.map((account) => {
  const counts = new Map<string, number>();
  for (const b of s.beats)
    if (s.posts[b.n - 1]?.username === account) for (const w of b.written_as) counts.set(w, (counts.get(w) ?? 0) + 1);
  return {
    account,
    posts: s.posts.filter((p) => p.username === account).length,
    characters: [...counts.entries()].sort((a, b) => b[1] - a[1]).map(([w]) => w),
  };
});

// Every name a character goes by, so "Rafael" and "Raffe" count as the same person.
const key = (n: string) => n.trim().toLowerCase();
const canonical = new Map<string, string>();
for (const a of s.aliases ?? []) for (const n of [a.name, ...a.also_called]) canonical.set(key(n), a.name);
const canon = (n: string) => canonical.get(key(n)) ?? n.trim();

const written = new Set(s.beats.flatMap((b) => b.written_as).map((n) => key(canon(n))));
const present = new Set(s.beats.flatMap((b) => [...b.present, ...b.written_as]).map((n) => key(canon(n))));
// Also appearing: in the scene, but nobody posted as them (NPCs/PPCs voiced inside others' posts).
const appearing = [...new Set(s.beats.flatMap((b) => b.present).map(canon))].filter((n) => !written.has(key(n)));
// Mentioned: talked about but never present under any of their names.
const mentioned = s.mentioned_characters.filter((m) => !present.has(key(canon(m.name))));
const aka = (n: string) => {
  const a = (s.aliases ?? []).find((x) => key(x.name) === key(n));
  return a?.also_called.length ? ` (also: ${a.also_called.join(", ")})` : "";
};

const md = [
  `# ${s.subject}`,
  ``,
  `${s.forum} · ${s.posts.length} posts · ${date(s.posts[0].dateline)} to ${date(s.posts.at(-1)!.dateline)}`,
  `_Summary by ${s.model}, ${s.generated_at.slice(0, 10)}_`,
  ``,
  `## Participants`,
  ...participants.map(
    (p) => `- **${p.characters.map(canon).filter((c, i, a) => a.indexOf(c) === i).map((c) => c + aka(c)).join(", ") || p.account}** (account: ${p.account}, ${p.posts} posts)`,
  ),
  ``,
  `## Also appearing`,
  ...(appearing.length ? appearing.map((n) => `- ${n}${aka(n)}`) : ["- (none)"]),
  ``,
  `## Mentioned characters`,
  ...(mentioned.length ? mentioned.map((m) => `- **${m.name}**${aka(m.name)}: ${m.context}`) : ["- (none)"]),
  ``,
  `## Major events`,
  ...s.events.map((e) => `- ${e.event}${e.posts.length ? ` (${e.posts.map(link).join(", ")})` : ""}`),
  ``,
  `## Post by post`,
  ...s.beats.map((b) => `- ${link(b.n)} **${b.written_as.join(", ")}**: ${b.beat}`),
  ``,
].join("\n");

await writeFile(`${DIR}/thread-${tid}.md`, md);
console.log(`Wrote ${DIR}/thread-${tid}.md`);
