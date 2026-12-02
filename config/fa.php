<?php

/*
|--------------------------------------------------------------------------
| The First Age platform settings
|--------------------------------------------------------------------------
|
| Defaults for site-wide settings. Values staff can change at runtime live
| in the site_settings table (see App\Support\SiteSettings); these are the
| fallbacks used until a value is saved there.
|
*/

return [

    // Preview mode, for showing members the new site before switch day
    // (see docs/go-live.md). Everything posted there is thrown away when
    // the site launches, so: a banner on every page saying so, with a link
    // for feedback; no new sign-ups (members log in with their forum
    // logins); no Discord posts; and nothing indexed by search engines.
    'preview' => [
        'enabled' => (bool) env('FA_PREVIEW', false),
        'feedback_url' => env('FA_PREVIEW_FEEDBACK_URL'),
    ],

    'defaults' => [
        // Light/dark mode for visitors and members who have not picked one:
        // 'dark', 'light' or 'system' (follow the device).
        'appearance' => env('FA_DEFAULT_APPEARANCE', 'dark'),

        // Time zone for visitors and for members who have not set one.
        'timezone' => env('FA_DEFAULT_TIMEZONE', 'UTC'),

        // The in-game year the story is in. Admins change it in site settings.
        'game_year' => 2047,

        // The forum the home page's In Game Current Events column reads
        // (MyBB's Current Events forum keeps its id, 9). Admins change it
        // in site settings.
        'current_events_forum' => 9,

        // "Contact staff" opens a private message to this account.
        'contact_account' => env('FA_CONTACT_ACCOUNT', 'Ascendancy'),

        // Who's online: search-engine bots, recognised by a piece of their
        // browser identification (case-insensitive). Staff edit the list.
        'online_bots' => [
            ['name' => 'Googlebot', 'match' => 'googlebot'],
            ['name' => 'Bingbot', 'match' => 'bingbot'],
            ['name' => 'DuckDuckBot', 'match' => 'duckduckbot'],
            ['name' => 'Yandex', 'match' => 'yandex'],
            ['name' => 'Baidu', 'match' => 'baiduspider'],
            ['name' => 'Applebot', 'match' => 'applebot'],
            ['name' => 'Yahoo! Slurp', 'match' => 'slurp'],
            ['name' => 'Ahrefs', 'match' => 'ahrefsbot'],
            ['name' => 'Semrush', 'match' => 'semrushbot'],
            ['name' => 'Facebook', 'match' => 'facebookexternalhit'],
            ['name' => 'Discord', 'match' => 'discordbot'],
            ['name' => 'Twitter', 'match' => 'twitterbot'],
            ['name' => 'GPTBot', 'match' => 'gptbot'],
            ['name' => 'ClaudeBot', 'match' => 'claudebot'],
            ['name' => 'Common Crawl', 'match' => 'ccbot'],
        ],
    ],

    'contact' => [
        // Where visitors' Contact staff messages are emailed. Unset: the
        // staff account's own email (fa.defaults.contact_account).
        'email' => env('FA_CONTACT_EMAIL'),
    ],

    'online' => [
        // Online means active in the last this many minutes.
        'minutes' => 15,
    ],

    'signup' => [
        // Members must be at least this old to join.
        'minimum_age' => 13,

        // Sign-ups that never confirm their email are removed after this many days.
        'unconfirmed_days' => (int) env('FA_SIGNUP_UNCONFIRMED_DAYS', 30),

        // Confirmed sign-ups still waiting for staff approval are removed after this many days.
        'unapproved_days' => (int) env('FA_SIGNUP_UNAPPROVED_DAYS', 30),

        // Sign-up attempts allowed per IP address per hour.
        'per_ip_per_hour' => (int) env('FA_SIGNUP_PER_IP_PER_HOUR', 5),
    ],

    // The versions of the Rules and Terms that sign-ups agree to. Bump these
    // when the pages change; each agreement is recorded with its version.
    'agreements' => [
        'rules_version' => env('FA_RULES_VERSION', '2026-11-draft'),
        'terms_version' => env('FA_TERMS_VERSION', '2026-11-draft'),
    ],

    'accounts' => [
        // Members can rename their account once per this interval; staff any time.
        'rename_interval' => '1 month',
    ],

];
