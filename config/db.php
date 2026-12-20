<?php
require_once __DIR__ . '/db.local.php';

const DB_HOST = '127.0.0.1';
const DB_PORT = '5432';
const DB_NAME = 'nogopatmolo_data';
const DB_USER = 'postgres';

const BASE_URL = '/';

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('pgsql:host=%s;port=%s;dbname=%s', DB_HOST, DB_PORT, DB_NAME);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET search_path TO public");
    }
    return $pdo;
}
