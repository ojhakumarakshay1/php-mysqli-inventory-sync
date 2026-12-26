<?php
declare(strict_types=1);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function getDbConnection(): mysqli
{
    $host = getenv('DB_HOST') ?: '127.0.0.1';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: '';
    $name = getenv('DB_NAME') ?: 'inventory_demo';
    $port = (int)(getenv('DB_PORT') ?: 3306);

    $db = new mysqli($host, $user, $pass, $name, $port);
    $db->set_charset('utf8mb4');

    return $db;
}
