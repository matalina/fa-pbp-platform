# Go-live runbook: new.thefirstage.org

How the new site goes live on the DigitalOcean server, next to the old
forum, WordPress site and wiki. It holds no passwords, keys or member
data: every secret is made on the server or copied in from the service
that issued it.

The plan in one line: set the server up ahead of time, then on switch day
make the old sites read-only, run one import, review the matches with the
site closed, and open it.

|            |                                                                               |
| ---------- | ----------------------------------------------------------------------------- |
| Server     | `alicia@104.131.23.209` (sudo needs your password)                            |
| App folder | `/home/alicia/projects/fa-pbp-platform`                                       |
| Database   | `fa_platform` (new); the old data stays in `fa_home`                          |
| Address    | `https://new.thefirstage.org`, with paths: /forums, /wiki, /chat, /characters |
| Rehearsed  | On Ouroboros against the 28 Nov 2026 dump: see [Rehearsal](#rehearsal)        |

Commands marked **sudo** are one quote-free line to paste into PowerShell
on your own computer. `-t` lets sudo ask for your password. Each runs a
script from `deploy/live/` in the app folder, prints what it did, and is
safe to run again. Everything else runs as `alicia` on the server, after
`ssh alicia@104.131.23.209`.

## Before switch day

### 1. Outside services

- **DNS**: add an `A` record for `new.thefirstage.org` pointing at
  `104.131.23.209` (same as the other subdomains).
- **Mailgun**: check the sending domain still works, and note its SMTP
  login and password (Sending → Domain settings → SMTP credentials). The
  site sends only sign-up confirmations, account-approved emails,
  password resets and Contact staff messages.
- **Discord** (optional): make a webhook for each channel the site posts
  to (Server settings → Integrations → Webhooks). Staff paste them into
  **Staff → Discord** after the site opens; they're stored encrypted,
  never in `.env`.
- **Unsplash** (optional): a developer app and its access key; apply for
  production access before launch.
- **Google sign-in**: not built yet, so nothing to set up now.

### 2. Get the code (as alicia)

```sh
cd ~/projects
git clone https://github.com/matalina/fa-pbp-platform.git
cd fa-pbp-platform
composer install --no-dev --optimize-autoloader
npm ci
```

### 3. Server setup (sudo, once)

PHP extensions, a PHP-FPM pool for the site (runs as alicia, 16 MB
uploads), and automatic security updates:

```powershell
ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/1-php-and-updates.sh
```

The database and its user, read access to `fa_home`, and the database
added to the nightly dumps (`~/bin/fa-db-dump.sh` then dumps `fa_home`
and `fa_platform`). The password is made on the server and saved in
`~/.config/fa-platform/db.pass`; it is never printed:

```powershell
ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/2-database.sh
```

The nginx site and its HTTPS certificate (needs the DNS record from step
1; the script checks it first):

```powershell
ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/3-nginx-https.sh
```

### 4. Settings and build (as alicia)

```sh
cd ~/projects/fa-pbp-platform
cp deploy/live/env.example .env
chmod 600 .env
nano .env        # fill in every <…>; the comments say where each comes from
php artisan key:generate
php artisan down --with-secret     # closed until it opens; note the secret it prints
npm run build:ssr
php artisan storage:link
```

What goes in `.env`, in short (`deploy/live/env.example` has them all):

| Setting                                                | Value                                                                         |
| ------------------------------------------------------ | ----------------------------------------------------------------------------- |
| `APP_URL`                                              | `https://new.thefirstage.org`                                                 |
| `DB_PASSWORD`                                          | the contents of `~/.config/fa-platform/db.pass`                               |
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | new random values (the file shows a command that makes them)                  |
| `REVERB_HOST`                                          | `new.thefirstage.org`                                                         |
| `MAIL_*`                                               | Mailgun's SMTP host, login and password; a from address on the Mailgun domain |
| `FA_CONTACT_EMAIL`                                     | the staff inbox for the Contact staff form                                    |
| `MYBB_DB_DATABASE`, `WORDPRESS_DB_DATABASE`            | `fa_home` (prefixes `mybb_` and `wp_`)                                        |
| `MYBB_UPLOADS_PATH`                                    | `/home/alicia/projects/forums/uploads`                                        |
| `FA_IMPORT_OLD_HOSTS`                                  | the old servers' IP addresses, comma-separated                                |
| `UNSPLASH_ACCESS_KEY`                                  | when you have one                                                             |
| `FA_PREVIEW`, `FA_PREVIEW_FEEDBACK_URL`                | `true` and the feedback link while members preview it; see [Preview](#preview-before-switch-day) |

### 5. Background services (sudo)

Reverb (chat and live notifications), SSR (pages as HTML for search
engines), the queue worker (notifications, Discord, FAbot) and the
scheduler (nightly clean-ups):

```powershell
ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/4-services.sh
```

### 6. Try the import ahead of time (optional, as alicia)

The import only reads `fa_home`, so it can run any time before switch day
to see the numbers; switch day starts over with a fresh run:

```sh
php artisan fa:upgrade --force
php artisan db:wipe --force     # throw the trial away
```

Images downloaded in a trial are kept in `storage/` and reused later, so
switch day is faster.

## Preview before switch day

Members can try the new site at `new.thefirstage.org` while the old one
carries on as normal. With `FA_PREVIEW=true` in `.env`:

- every page has a banner: this is a preview, anything posted here is
  deleted at launch, and a link to `FA_PREVIEW_FEEDBACK_URL`;
- sign-ups are closed: members log in with their forum name and password
  (the import brings the old logins over), and can reset a forgotten
  password by email as usual;
- nothing goes to Discord, and search engines are asked to stay out.

To open it, after steps 1 to 5 above (as alicia):

```sh
cd ~/projects/fa-pbp-platform
php artisan fa:upgrade --force   # loads a snapshot of the old site
php artisan optimize
php artisan up
```

Then tell members the address and where to leave feedback. Keep feedback
somewhere that lasts (Discord, or a thread on the old forum): anything
posted on the preview is deleted.

**Updating it** as feedback comes in:

```sh
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build:ssr
php artisan migrate --force && php artisan optimize
php artisan queue:restart && php artisan reverb:restart
```

**Newer posts from the old forum** come across by running
`php artisan fa:upgrade --force` again. It adds and updates; whatever
members did on the preview stays until switch day.

## Switch day

1. **Tell members** (Discord, a forum announcement, the old chat) that
   the old forum and wiki become read-only, and when.

2. **Make the old forum and wiki read-only (sudo).** Reading still works;
   posting, editing, messages, sign-ups and WordPress sign-in don't:

    ```powershell
    ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/5-old-sites-read-only.sh
    ```

3. **Take a dump** of the frozen data, so the import and any rollback
   start from the same place:

    ```sh
    ~/bin/fa-db-dump.sh
    ```

4. **Clear out the preview, update the code and run the import** (as
   alicia). `db:wipe` deletes everything members did on the preview, so
   the import starts from nothing; set `FA_PREVIEW=false` in `.env` first.
   Files members uploaded on the preview stay in `storage/` but nothing
   links to them any more:

    ```sh
    cd ~/projects/fa-pbp-platform
    nano .env                       # FA_PREVIEW=false
    php artisan down --with-secret  # note the new secret
    php artisan db:wipe --force
    git pull
    composer install --no-dev --optimize-autoloader
    npm ci && npm run build:ssr
    php artisan fa:upgrade --force
    php artisan optimize
    php artisan queue:restart && php artisan reverb:restart
    ```

    `fa:upgrade` runs the migrations, then every import in order
    (accounts, forums, profiles, wiki with bios and past lives, site pages
    and news, the forums again for media links, private messages),
    downloads the images, and ends with counts, how long each step took,
    and a check that the admins are exactly akddev and Ascendancy and that
    Thalia and Nox edit every page without admin rights. If a step fails it
    stops and says how to carry on (`--from=<step>`). It is safe to run
    again.

5. **Review the matches.** Open the secret address `php artisan down`
   printed (`https://new.thefirstage.org/<secret>`): it lets you in while
   the site is closed. Sign in as Ascendancy (staff tools need two-factor
   login: set it up under Settings → Security the first time) and go to
   **Staff → Switch-day review** (`/staff/import-review`): logins folded by
   email, characters with their bio threads, wiki pages and past lives,
   Statistics rows, links the import couldn't map and files it couldn't
   fetch. Confirm or fix each suggested row; re-runs keep your choices.
   When you're done, apply them (no downloads this time):

    ```sh
    php artisan fa:upgrade --from=accounts --skip-downloads --force
    ```

6. **Open the site:**

    ```sh
    php artisan up
    ```

7. **Afterwards**: add the Discord webhooks in **Staff → Discord**, switch
   on Unsplash in **Admin → Site settings** if you have a key, and post the
   news.

## Rollback

Before the site opens, nothing has changed for members except the
read-only old sites. To go back:

```powershell
ssh -t alicia@104.131.23.209 sudo bash /home/alicia/projects/fa-pbp-platform/deploy/live/5-old-sites-writable.sh
```

After it opens:

1. Close the new site: `php artisan down` (as alicia). Its database
   stays as it is.
2. Make the old sites writable again (the sudo line above).
3. Tell members. Anything posted on the new site in between is in
   `fa_platform` only; the old forum doesn't get it.

To try the switch again later: `php artisan db:wipe --force`, then
`php artisan fa:upgrade --force` against the old data.

The old sites' own files and tables are never changed by any of this: the
import only reads `fa_home`, and read-only is two nginx lines, with copies
of the files they went into saved next to them
(`*.before-readonly-<date>`).

## Rehearsal

Rehearsed on Ouroboros on 28 Nov 2026 with `main`, as a fresh install
(its own checkout, `APP_ENV=production`, an empty database), against the
newest live dump loaded into a database of its own, downloading every
image from the live sites:

| Step                                  | Time           |
| ------------------------------------- | -------------- |
| migrate                               | 7 s            |
| accounts                              | 0.4 s          |
| forums (and their images)             | 2 min 38 s     |
| profiles                              | 4 s            |
| wiki, bios, past lives (8,180 images) | 13 min 59 s    |
| site pages and news                   | 6 s            |
| forums again (media links)            | 6 s            |
| private messages                      | 5 s            |
| **Total**                             | **17 min 4 s** |

Running it again (`--skip-downloads`) took 31 seconds and changed no
counts.

What it imported: 83 logins, 238 characters, 37 forums and categories,
1,927 threads (32 of them news), 23,674 posts, 674 subscriptions, 1,079
conversations with 7,125 messages, 552 wiki pages (206 past lives), 214
bio pages, 12 site pages, 62 wiki categories, 322 comments and 9,232
files; 121 files couldn't be fetched. Left for review: 6 login folds, 32
Statistics rows, 14 character wiki pages and 91 past lives. Admins:
akddev and Ascendancy; Thalia and Nox edit every page without admin.

## Later: the main domain

When the site moves to thefirstage.org: point the old subdomains
(forums., wiki., story., characters., tools., chat.) at redirects to the
new paths, update `APP_URL` and `REVERB_HOST`, the Discord, Unsplash and
Google settings, and submit `/sitemap.xml` to search engines. The site
already redirects old forum, wiki and story addresses by path.
