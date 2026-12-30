<?php

return [
    'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),

    'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),

    'redirect_uri' => env('GOOGLE_DRIVE_REDIRECT_URI'),

    'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),

    'root_folder_id' => env('GOOGLE_DRIVE_ROOT_FOLDER_ID'),

    'root_folder_name' => 'SIDOKSPI - PDAM Tirta Pinang',

    'scopes' => [
        \Google\Service\Drive::DRIVE_FILE,
    ],
];
