/** Reading threads and posts from the MyBB database, and the text cleanup the models see. */
import "dotenv/config";
import mysql from "mysql2/promise";

export const prefix = process.env.MYBB_TABLE_PREFIX ?? "mybb_";

/** Categories whose forums are not story: News & Discussion (3), Alternate Timelines (31). */
export const SKIP_CATEGORY_PREFIXES = (process.env.SKIP_CATEGORIES ?? "3,31")
  .split(",")
  .map((c) => `${c.trim()},`);

export function connect() {
  return mysql.createConnection({
    host: process.env.DB_HOST,
    port: Number(process.env.DB_PORT ?? 3306),
    user: process.env.DB_USERNAME,
    password: process.env.DB_PASSWORD,
    database: process.env.MYBB_DB_DATABASE,
    charset: "utf8mb4",
  });
}

export interface ThreadRow {
  tid: number;
  subject: string;
  fid: number;
  forum: string;
  dateline: number;
}

export interface Post {
  n: number;
  pid: number;
  uid: number;
  username: string;
  dateline: number;
  date: string;
  message: string; // raw BBCode
  clean: string; // what the model is given
}

/** Story threads in posting order: visible, not sticky, not a "Moved" stub, not in a skipped category. */
export async function storyThreads(db: mysql.Connection): Promise<ThreadRow[]> {
  const skip = SKIP_CATEGORY_PREFIXES.map(() => "f.parentlist NOT LIKE ?").join(" AND ");
  const [rows] = await db.query<mysql.RowDataPacket[]>(
    `SELECT t.tid, t.subject, t.fid, f.name AS forum, t.dateline
     FROM ${prefix}threads t JOIN ${prefix}forums f ON f.fid = t.fid
     WHERE t.visible = 1 AND t.sticky = 0 AND t.closed NOT LIKE 'moved|%' AND ${skip}
       AND EXISTS (SELECT 1 FROM ${prefix}posts p WHERE p.tid = t.tid AND p.visible = 1)
     ORDER BY t.dateline, t.tid`,
    SKIP_CATEGORY_PREFIXES.map((p) => `${p}%`),
  );
  return rows as ThreadRow[];
}

export async function threadInfo(db: mysql.Connection, tid: number): Promise<ThreadRow | undefined> {
  const [rows] = await db.query<mysql.RowDataPacket[]>(
    `SELECT t.tid, t.subject, t.fid, f.name AS forum, t.dateline
     FROM ${prefix}threads t JOIN ${prefix}forums f ON f.fid = t.fid WHERE t.tid = ?`,
    [tid],
  );
  return rows[0] as ThreadRow | undefined;
}

export async function threadPosts(db: mysql.Connection, tid: number): Promise<Post[]> {
  const [rows] = await db.query<mysql.RowDataPacket[]>(
    `SELECT pid, uid, username, dateline, message FROM ${prefix}posts
     WHERE tid = ? AND visible = 1 ORDER BY dateline, pid`,
    [tid],
  );
  return (rows as Omit<Post, "n" | "date" | "clean">[]).map((r, i) => ({
    ...r,
    n: i + 1,
    date: isoDate(r.dateline),
    clean: cleanBBCode(r.message),
  }));
}

/** Biographies & Backstory: one bio per account (main character). PPC board: player-played characters. */
const BIO_FORUM = Number(process.env.BIO_FORUM ?? 10);
const PPC_FORUM = Number(process.env.PPC_FORUM ?? 30);

export interface CastEntry {
  uid: number;
  account: string;
  main: string[]; // bio thread titles, e.g. "Nox Durante", "Methos aka Adam Turner"
  ppcs: string[]; // PPC board thread titles
}

/** The registered characters of each posting account, from bio and PPC thread titles. */
export async function castFor(db: mysql.Connection, posts: Post[]): Promise<CastEntry[]> {
  const accounts = new Map<number, string>();
  for (const p of posts) if (!accounts.has(p.uid)) accounts.set(p.uid, p.username);
  if (!accounts.size) return [];
  const [rows] = await db.query<mysql.RowDataPacket[]>(
    `SELECT uid, fid, subject FROM ${prefix}threads
     WHERE fid IN (?, ?) AND visible = 1 AND uid IN (?) ORDER BY dateline`,
    [BIO_FORUM, PPC_FORUM, [...accounts.keys()]],
  );
  return [...accounts].map(([uid, account]) => ({
    uid,
    account,
    main: rows.filter((r) => r.uid === uid && r.fid === BIO_FORUM).map((r) => String(r.subject)),
    ppcs: rows.filter((r) => r.uid === uid && r.fid === PPC_FORUM).map((r) => String(r.subject)),
  }));
}

export function cleanBBCode(text: string): string {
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

export const isoDate = (unix: number) => new Date(unix * 1000).toISOString().slice(0, 10);

export const formatPost = (p: Post) =>
  `<post n="${p.n}" account="${p.username}" date="${p.date}">\n${p.clean}\n</post>`;
