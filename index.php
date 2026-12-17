<?php

declare(strict_types=1);

require_once __DIR__ . '/utils/FileValidator.php';
require_once __DIR__ . '/utils/CsvReader.php';
require_once __DIR__ . '/utils/DataNormalizer.php';
require_once __DIR__ . '/utils/ReasonCodes.php';

require_once __DIR__ . '/services/DataCheckerService.php';
require_once __DIR__ . '/services/ImportPreviewService.php';

require_once __DIR__ . '/utils/Database.php';

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

$pdo = new Database();

$previewService = new ImportPreviewService($pdo->getConnection());

/**
 * POST /upload
 */
if ($uri === '/upload' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_FILES['file']) ||
        $_FILES['file']['error'] !== UPLOAD_ERR_OK
    ) {
        http_response_code(400);

        echo json_encode([
            'status' => 'error',
            'message' => 'No file uploaded or upload error occurred.'
        ]);

        exit;
    }

    try {

        FileValidator::validateUploadedCsv($_FILES['file']);

        $importId = $previewService->createPreview(
            $_FILES['file']['tmp_name']
        );

        $summary = $previewService->getSummary($importId);

        http_response_code(201);

        echo json_encode([
            'status' => 'success',
            'message' => 'Import preview generated successfully.',
            'import_id' => $importId,
            'summary' => $summary
        ]);

    } catch (InvalidArgumentException $e) {

        http_response_code(422);

        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);

    } catch (Throwable $e) {

        http_response_code(500);

        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);
    }

    exit;
}

/**
 * GET /imports/{id}/preview
 */
if (
    preg_match('#^/imports/(\d+)/preview$#', $uri, $matches) &&
    $_SERVER['REQUEST_METHOD'] === 'GET'
) {

    try {

        $importId = (int) $matches[1];

        $page = (int) ($_GET['page'] ?? 1);
        $limit = (int) ($_GET['limit'] ?? 50);
        $status = $_GET['status'] ?? 'all';

        $preview = $previewService->getPreview(
            $importId,
            $page,
            $limit,
            $status
        );

        echo json_encode([
            'status' => 'success',
            'data' => $preview
        ]);

    } catch (InvalidArgumentException $e) {

        http_response_code(422);

        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);

    } catch (Throwable $e) {

        http_response_code(500);

        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);
    }

    exit;
}

/**
 * GET /imports/{id}/summary
 */
if (
    preg_match('#^/imports/(\d+)/summary$#', $uri, $matches) &&
    $_SERVER['REQUEST_METHOD'] === 'GET'
) {

    try {

        $importId = (int) $matches[1];

        $summary = $previewService->getSummary($importId);

        echo json_encode([
            'status' => 'success',
            'data' => $summary
        ]);

    } catch (Throwable $e) {

        http_response_code(500);

        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);
    }

    exit;
}

if (
    preg_match('#^/imports/(\d+)/apply$#', $uri, $matches)
    && $_SERVER['REQUEST_METHOD'] === 'POST'
) {
    try {
        $importId = (int) $matches[1];

        if ($importId <= 0) {
            http_response_code(400);

            echo json_encode([
                'status' => 'error',
                'message' => 'Invalid import ID.'
            ]);

            exit;
        }

        $previewService = new ImportPreviewService($pdo->getConnection());

        $result = $previewService->applyImport($importId);

        http_response_code(200);

        echo json_encode([
            'status' => 'success',
            'message' => 'Import successfully applied.',
            'data' => $result
        ]);

    } catch (RuntimeException $e) {
        http_response_code(400);

        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);

    } catch (Throwable $e) {
        http_response_code(500);

        echo json_encode([
            'status' => 'error',
            'message' => $e->getMessage()
        ]);
    }

    exit;
}

http_response_code(404);

echo json_encode([
    'status' => 'error',
    'message' => 'Route not found.'
]);