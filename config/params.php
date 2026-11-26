<?php

return [
    'adminEmail' => 'admin@example.com',
    'senderEmail' => 'noreply@example.com',
    'senderName' => 'Example.com mailer',

    'trello' => [
        'key' => $_ENV['TRELLO_KEY'] ?? '',
        'token' => $_ENV['TRELLO_TOKEN'] ?? '',
        'apiSecret' => $_ENV['TRELLO_API_SECRET'] ?? '',
        'webhookCallbackUrl' => $_ENV['TRELLO_WEBHOOK_CALLBACK_URL'] ?? '',
    ],

    'googleDrive' => [
        'clientId' => $_ENV['GOOGLE_OAUTH_CLIENT_ID'] ?? '',
        'clientSecret' => $_ENV['GOOGLE_OAUTH_CLIENT_SECRET'] ?? '',
        'redirectUri' => $_ENV['GOOGLE_OAUTH_REDIRECT_URI'] ?? '',
        'rootFolderId' => $_ENV['GOOGLE_DRIVE_ROOT_FOLDER_ID'] ?? '',
    ],
];
