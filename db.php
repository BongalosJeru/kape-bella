<?php
// Set these variables in Apache and in the CLI environment for local setup.
$user = getenv('KAPE_DB_USER');
if ($user === false || $user === '') {
    exit("Set KAPE_DB_USER before running Kapé Bella.\n");
}
$host = getenv('KAPE_DB_HOST') ?: 'localhost';
$db = getenv('KAPE_DB_NAME') ?: 'kape_bela_db';
$pass = getenv('KAPE_DB_PASSWORD');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = mysqli_connect($host, $user, $pass === false ? '' : $pass, $db);
    mysqli_set_charset($conn, 'utf8mb4');
} catch (mysqli_sql_exception $error) {
    http_response_code(500);
    exit("Database connection failed. Check the local configuration.\n");
}
unset($pass);
