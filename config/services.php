<?php

return [
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', 'http://localhost:8000/auth/google/callback'),
        'scopes' => [
            'openid',
            'email',
            'profile',
            'https://www.googleapis.com/auth/spreadsheets',
            // Drive penuh: membaca tanda tangan dan (tahap 2) mengunggah ke folder yang sudah ada.
            'https://www.googleapis.com/auth/drive',
        ],
        // Hanya email ini yang boleh login (pisahkan dengan koma).
        'allowed_emails' => array_filter(array_map('trim', explode(',', (string) env('GOOGLE_ALLOWED_EMAILS', 'adminunitsolo@idn.sch.id')))),
    ],
];
