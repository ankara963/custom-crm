<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'outlook' => [
        'url' => env('OUTLOOK_FORWARDER_BASE_URL'),
        'key' => env('OUTLOOK_FORWARDER_API_KEY'),
        'mailbox' => env('OUTLOOK_MAILBOX_ID'),
        'address' => env('OUTLOOK_MAILBOX_ADDRESS'),
        'aliases' => array_filter(array_map('trim', explode(',', (string) env('OUTLOOK_MAILBOX_ALIASES', '')))),
        'templates' => [
            ['name' => 'Quote follow-up', 'subject' => 'Your quote {{quote_number}}', 'body' => "Hi {{name}},\n\nDo you have any questions about your quote for {{service}}? I’m happy to walk through it with you."],
            ['name' => 'Document request', 'subject' => 'Documents for {{service}}', 'body' => "Hi {{name}},\n\nPlease let me know a good time to discuss which documents we need for {{service}} and how to share them securely."],
            ['name' => 'Payment follow-up', 'subject' => 'Payment follow-up', 'body' => "Hi {{name}},\n\nI’m following up on your payment schedule. Would you like to review the next due date together?"],
        ],
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
