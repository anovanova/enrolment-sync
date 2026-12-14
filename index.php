<?php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json");

$dsn = sprintf(
    "pgsql:host=%s;port=5432;dbname=%s;",
    getenv('DB_HOST') ?: 'db',
    getenv('DB_NAME') ?: 'sync'
);

try {
    $pdo = new PDO($dsn, getenv('DB_USER') ?: 'sync', getenv('DB_PASSWORD') ?: 'sync');
    echo json_encode(["status" => "Connected to PostgreSQL!"]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["error" => $e->getMessage()]);
}