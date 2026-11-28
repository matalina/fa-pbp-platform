<?php

/*
|--------------------------------------------------------------------------
| MyBB and WordPress import
|--------------------------------------------------------------------------
|
| Where the old data lives and which old accounts get special treatment.
| Only MyBB uids are listed here, never names or emails: the repository is
| public. See `php artisan fa:import-accounts --help`.
|
*/

return [

    'mybb' => [
        'connection' => env('MYBB_DB_CONNECTION', 'mybb'),
        'prefix' => env('MYBB_TABLE_PREFIX', 'mybb_'),
    ],

    // Optional: WordPress users give logins their WordPress name and put
    // wiki authors into Wiki editors. Leave the database unset to skip.
    'wordpress' => [
        'connection' => env('WORDPRESS_DB_DATABASE') ? env('WORDPRESS_DB_CONNECTION', 'wordpress') : null,
        'prefix' => env('WORDPRESS_TABLE_PREFIX', 'wp_'),
    ],

    'uids' => [
        // MyBB rows that are an account, not a character (the site owner's
        // OOC admin account). They become a login with no character.
        'account_only' => [1],

        // Logins built from these uids get admin rights. Admin belongs to a
        // login, never to a character.
        'admins' => [1, 13],

        // Logins put in the Staff group.
        'staff' => [13],

        // Logins that edit every wiki and main site page without admin:
        // Wiki editors plus the Site editors group.
        'site_editors' => [109, 83],
    ],

    // fa:import-forums: threads, posts, attachments and subscriptions.
    'forums' => [
        // Categories whose posts show as the owner's account (OOC). Every
        // other category is IC, where posts stay as their character.
        'ooc_categories' => [3],

        // Forums in those categories whose posts stay with their characters
        // (Biographies & Backstory), with their sub-forums.
        'keep_character_forums' => [10],

        // Forums where posts may be written as a past life.
        'past_lives_forums' => [11],

        // MyBB usergroups that become site groups, for private forums.
        'groups' => [
            8 => ['slug' => 'beta-readers', 'name' => 'Beta-readers', 'description' => 'Can read and post in the Beta-Reader forum.'],
        ],
    ],

    // fa:import-profiles: the hand-kept Statistics table, by its page title
    // in WordPress (Yada Wiki page).
    'profiles' => [
        'statistics_page' => env('FA_IMPORT_STATISTICS_PAGE', 'Character Statistics'),

        // Characters (by uid) whose name is a title the import must not
        // replace with the full name; the full name becomes their
        // also-known-as name (Ascendancy, whose full name is Nikolai Brandon).
        'keep_names' => [13],
    ],

    // fa:import-wiki: the Yada Wiki pages and categories (WordPress).
    'wiki' => [
        // Category slugs whose pages (and sub-categories' pages) are
        // characters: they merge into their characters' bio pages.
        'character_categories' => ['characters'],

        // Category slugs of past lives (2nd to 7th Age).
        'past_life_categories' => ['past-life-2nd', 'past-life-3rd', 'past-life-4th', 'past-life-5th', 'past-life-6th', 'past-life-7th'],

        // WordPress post category whose posts each have a wiki page already.
        'mythos_category' => 'Mythos',

        // Characters with no wiki page start their bio from their bio thread.
        'seed_bios_from_threads' => true,

        // Bios live on characters, not in a forum: the rest of each bio
        // thread joins the character's bio, replies become comments on it,
        // NPC bios become wiki pages, and the Biographies forum is archived.
        'merge_bio_threads' => true,
    ],

    'files' => [
        // MyBB's uploads folder: a path on this server (on the live server at
        // switch-over), or else its web address.
        'uploads_path' => env('MYBB_UPLOADS_PATH'),
        'uploads_url' => env('MYBB_UPLOADS_URL', 'https://forums.thefirstage.org/uploads'),
        'concurrency' => (int) env('FA_IMPORT_FETCH_CONCURRENCY', 6),
        'timeout' => (int) env('FA_IMPORT_FETCH_TIMEOUT', 15),
        'max_bytes' => 15 * 1024 * 1024,
    ],

    'links' => [
        // Hosts the site has lived on: links to them are rewritten to new pages.
        'own_hosts' => [
            'thefirstage.org', 'www.thefirstage.org', 'forums.thefirstage.org',
            'new.thefirstage.org', 'wiki.thefirstage.org', 'thefirstage.just-us.net', 'www.thefirstage.just-us.net',
        ],
        // More of them, such as old server addresses, comma-separated in .env.
        'extra_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('FA_IMPORT_OLD_HOSTS', ''))))),

        // Where the forum lived before MyBB. Nothing maps there; links are listed.
        'old_forum_hosts' => ['w11.zetaboards.com', 's11.zetaboards.com'],
    ],

];
