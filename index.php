<?php
declare(strict_types=1);

require_once __DIR__ . '/utils/FileValidator.php';
require_once __DIR__ . '/utils/CsvReader.php';
require_once __DIR__ . '/utils/DataNormalizer.php';
require_once __DIR__ . '/utils/ReasonCodes.php';
require_once __DIR__ . '/services/DataCheckerService.php';

header("Access-Control-Allow-Origin: *");
header('Access-Control-Allow-Methods: POST');
header("Content-Type: application/json");

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($uri === '/upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'No file uploaded or upload error occurred.']);
        exit;
    }

    try {
        FileValidator::validateUploadedCsv($_FILES['file']);

        $service = new DataCheckerService();

        $results = $service->import($_FILES['file']['tmp_name']);
        http_response_code(200);
        echo json_encode(['status' => 'success', 'message' => "Successfully checked the data", 'data' => $results]);
    } catch (InvalidArgumentException $e) {
        http_response_code(422);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;

}

http_response_code(404);
echo json_encode(['error' => 'Route not found']);