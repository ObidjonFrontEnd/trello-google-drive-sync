<?php

$host = $_ENV['DB_HOST'] ?? 'db';
$port = $_ENV['DB_PORT'] ?? '5432';
$name = $_ENV['DB_NAME'] ?? 'trello_sync';
$dsn = "pgsql:host=$host;port=$port;dbname=$name";

if (!empty($_ENV['DB_SSLMODE'])) {
    $dsn .= ';sslmode=' . $_ENV['DB_SSLMODE'];
}

return [
    'class' => \yii\db\Connection::class,
    'dsn' => $dsn,
    'username' => $_ENV['DB_USER'] ?? 'trello_sync',
    'password' => $_ENV['DB_PASSWORD'] ?? 'trello_sync',
    'charset' => 'utf8',
];
