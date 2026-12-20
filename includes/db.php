<?php
function spendabenDb(): PDO {
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }

    $host = getenv('SPENDABEN_DB_HOST');
    $database = getenv('SPENDABEN_DB_NAME');
    $username = getenv('SPENDABEN_DB_USER');
    $password = getenv('SPENDABEN_DB_PASSWORD');
    $host = $host === false ? '127.0.0.1' : $host;
    $database = $database === false ? 'spendaben' : $database;
    $username = $username === false ? 'root' : $username;
    $password = $password === false ? '' : $password;

    $connection = new PDO(
        "mysql:host={$host};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );

    return $connection;
}
