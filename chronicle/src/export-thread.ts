/**
 * Export one thread's database fields (and the cleaned text the model sees) to JSON.
 *   npx tsx src/export-thread.ts 1006
 * Writes output/export/thread-<tid>.json and output/export/thread-<tid>-posts.txt
 */
import { writeFile, mkdir } from "node:fs/promises";
import { connect, threadInfo, threadPosts, formatPost } from "./mybb.js";

const tid = Number(process.argv[2]);
const db = await connect();
const thread = await threadInfo(db, tid);
if (!thread) throw new Error(`Thread ${tid} not found`);
const posts = await threadPosts(db, tid);
await db.end();

await mkdir("output/export", { recursive: true });
await writeFile(`output/export/thread-${tid}.json`, JSON.stringify({ ...thread, posts }, null, 2));
await writeFile(`output/export/thread-${tid}-posts.txt`, posts.map(formatPost).join("\n\n"));
console.log(`Exported ${posts.length} posts of "${thread.subject}" to output/export/`);
