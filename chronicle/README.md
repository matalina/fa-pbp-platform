# chronicle: nightly thread summaries

Summarises The First Age's in-character MyBB threads, oldest first, with
Claude Haiku (`claude -p` on a Pro plan). Each thread gets a factual record:
one beat per post, the major events, who was present, mentioned and
interacting, and their aliases. The site shows them on the Story page and
character pages.

It reads the **MyBB database** (the source of truth), not the platform's.
News & Discussion and Alternate Timelines are skipped, as are sticky threads.

## Setup

```sh
cd chronicle
npm install
cp ../.env .env   # or a .env with DB_HOST, DB_PORT, DB_USERNAME, DB_PASSWORD, DB_DATABASE for MyBB
```

## Running

```sh
npx tsx src/night-run.ts --status     # progress so far, no calls
npx tsx src/night-run.ts --only 1006  # one thread (re-does it)
npx tsx src/night-run.ts --limit 3    # at most 3 threads
```

Nightly: `deploy/` holds a systemd user timer (9pm) and service, with a stop
time (`STOP_AT`) and a usage cap (`NIGHT_BUDGET_USD`, about 1% of a Pro
plan's weekly allowance per $1). Install with:

```sh
cp deploy/fa-chronicle-night.* ~/.config/systemd/user/
systemctl --user daemon-reload && systemctl --user enable --now fa-chronicle-night.timer
```

Output goes to `output/summaries/` (not in git): `thread-<tid>.json` per
thread, plus `night.log`, `nights.csv` and `progress.csv`. Load them into the
site with `php artisan fa:import-summaries`. Re-running it is safe.

## Fixing what the summaries get wrong

Add a line to `glossary.md` (names, titles, renamed characters, who writes
whom), then re-do the affected threads with `--only <tid>`. Raising
`PROMPT_VERSION` in `src/night-run.ts` re-does every thread on later nights.
