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

];
