<?php

$params = require __DIR__ . '/params.php';
$db = require __DIR__ . '/db.php';

$config = [
    'id' => 'basic',
    'name' => 'Trello → Drive',
    'basePath' => dirname(__DIR__),
    'bootstrap' => ['log'],
    'container' => [
        'singletons' => [
            \yii\mail\MailerInterface::class => [
                'class' => \yii\symfonymailer\Mailer::class,
                // send all mails to a file by default.
                'useFileTransport' => true,
                'viewPath' => '@app/mail',
            ],
        ],
    ],
    'aliases' => [
        '@bower' => '@vendor/bower-asset',
        '@npm'   => '@vendor/npm-asset',
    ],
    'components' => [
        'request' => [
            'cookieValidationKey' => $_ENV['COOKIE_VALIDATION_KEY'] ?? '_3IVhexokCoPYzcwLOGyX4mf7h7QKwva',
        ],
        'cache' => [
            'class' => \yii\caching\FileCache::class,
        ],
        'user' => [
            'identityClass' => \app\models\User::class,
            'enableAutoLogin' => true,
        ],
        'errorHandler' => [
            'errorAction' => 'site/error',
        ],
        'mailer' => \yii\mail\MailerInterface::class,
        'log' => [
            'traceLevel' => YII_DEBUG ? 3 : 0,
            'targets' => [
                [
                    'class' => \yii\log\FileTarget::class,
                    'levels' => ['error', 'warning'],
                ],
            ],
        ],
        'db' => $db,
        'trello' => [
            'class' => \app\components\TrelloClient::class,
            'key' => $params['trello']['key'],
            'token' => $params['trello']['token'],
            'apiSecret' => $params['trello']['apiSecret'],
            'webhookCallbackUrl' => $params['trello']['webhookCallbackUrl'],
        ],
        'googleDrive' => [
            'class' => \app\components\GoogleDriveClient::class,
            'clientId' => $params['googleDrive']['clientId'],
            'clientSecret' => $params['googleDrive']['clientSecret'],
            'redirectUri' => $params['googleDrive']['redirectUri'],
            'rootFolderId' => $params['googleDrive']['rootFolderId'],
        ],
        'urlManager' => [
            'enablePrettyUrl' => true,
            'showScriptName' => false,
            'rules' => [
                'webhook/trello' => 'webhook/trello',
                'boards' => 'board/index',
                'boards/<action>' => 'board/<action>',
                'oauth/google/connect' => 'google-oauth/connect',
                'oauth/google/callback' => 'google-oauth/callback',
                'diagnostics' => 'diagnostics/index',
            ],
        ],
    ],
    'params' => $params,
];

if (YII_ENV_DEV) {
    // configuration adjustments for 'dev' environment
    $config['bootstrap'][] = 'debug';
    $config['modules']['debug'] = [
        'class' => \yii\debug\Module::class,
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];

    $config['bootstrap'][] = 'gii';
    $config['modules']['gii'] = [
        'class' => \yii\gii\Module::class,
        // uncomment the following to add your IP if you are not connecting from localhost.
        //'allowedIPs' => ['127.0.0.1', '::1'],
    ];
}

return $config;
