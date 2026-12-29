<?php

return [
    'document_max_kb' => max(1, (int) env('CRM_DOCUMENT_MAX_KB', 5120)),
    'call_outcomes' => ['Connected', 'No answer', 'Left voicemail'],
    'timezone' => env('DEMO_TIMEZONE', 'America/New_York'),
    'now' => env('DEMO_NOW', '2027-01-15 12:00:00'),
];
