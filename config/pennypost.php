<?php

$contact = env('PENNYPOST_CONTACT_EMAIL', 'pennypost@vjbe.net');

return [
    'contact_email' => $contact,
    'feedback_email' => env('PENNYPOST_FEEDBACK_EMAIL', $contact),
    'repository_url' => rtrim(env('PENNYPOST_REPOSITORY_URL', 'https://github.com/veazmanov/pennypost'), '/'),

    'login_link_minutes' => max(1, (int) env('PENNYPOST_LOGIN_LINK_MINUTES', 15)),
    'max_letter_length' => max(1, (int) env('PENNYPOST_MAX_LETTER_LENGTH', 20000)),
    'max_enclosures' => max(1, (int) env('PENNYPOST_MAX_ENCLOSURES', 5)),
    'max_enclosure_length' => max(1, (int) env('PENNYPOST_MAX_ENCLOSURE_LENGTH', 2048)),
    'letters_per_page' => max(1, (int) env('PENNYPOST_LETTERS_PER_PAGE', 25)),
    'drafts_per_page' => max(1, (int) env('PENNYPOST_DRAFTS_PER_PAGE', 15)),

    /*
    |--------------------------------------------------------------------------
    | Delivery Schedule
    |--------------------------------------------------------------------------
    |
    | Delivery runs daily, including weekends. Each sealed letter spends
    | at least 24 hours in transit before the next delivery in UTC.
    |
    */

    'delivery_days' => range(0, 6),

    'delivery_time' => '12:00',

    /*
    |--------------------------------------------------------------------------
    | Short Profile URL
    |--------------------------------------------------------------------------
    |
    | The short redirect domain (see the pp.vjbe.net Caddy block) that
    | bounces /{username} and /@{username} to the real public profile at
    | /u/{username}. Used only for what "Copy public profile" hands the
    | user — the "View public profile" link and the canonical page itself
    | are unaffected. If unset, copying falls back to the full URL.
    |
    */

    'short_profile_domain' => env('PENNYPOST_SHORT_PROFILE_DOMAIN'),

];
