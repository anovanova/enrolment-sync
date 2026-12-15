<?php

declare(strict_types=1);

class FileValidator
{
    private const ALLOWED_MIME_TYPES = ['text/csv', 'text/plain', 'application/csv'];
    public const DEFAULT_MAX_BYTES = 32 * 1024 * 1024; // 32 MB

    public const EXPECTED_HEADERS = ['email', 'first_name', 'last_name', 'course_code', 'role', 'starts_at', 'ends_at', 'status', 'source_updated_at', 'notes'];

    public static function validateCsvPath(
        string $filePath,
        ?string $originalName = null,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): void {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new InvalidArgumentException("File not found or not readable: {$filePath}");
        }

        // 1. Check if file is completely empty (0 bytes)
        $size = filesize($filePath);
        if ($size === false || $size === 0) {
            throw new InvalidArgumentException("CSV file is empty.");
        }

        if ($size > $maxBytes) {
            throw new InvalidArgumentException("File exceeds maximum allowed size of {$maxBytes} bytes.");
        }

        $nameToCheck = $originalName ?? $filePath;
        $extension = strtolower(pathinfo($nameToCheck, PATHINFO_EXTENSION));

        if ($extension !== 'csv') {
            throw new InvalidArgumentException("Invalid file extension. Only .csv files are allowed.");
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($filePath);

        if (!in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw new InvalidArgumentException("Invalid file content. Expected a valid CSV.");
        }

        // 2. Validate CSV structure (header + at least one non-empty data row)
        self::validateCsvStructure($filePath);
    }

    public static function validateUploadedCsv(
        array $fileInput,
        int $maxBytes = self::DEFAULT_MAX_BYTES
    ): void {
        if (!isset($fileInput['error']) || $fileInput['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException("No file uploaded or upload error occurred.");
        }

        self::validateCsvPath($fileInput['tmp_name'], $fileInput['name'], $maxBytes);
    }

    private static function validateCsvStructure(string $filePath): void
    {
        $handle = fopen($filePath, 'r');
        if ($handle === false) {
            throw new InvalidArgumentException("Unable to open CSV file.");
        }

        try {
            $headers = fgetcsv($handle, escape: '');

            // File only contained whitespace/newlines
            if ($headers === false || $headers === [null]) {
                throw new InvalidArgumentException("CSV file is empty or contains no headers.");
            }

            // Strip UTF-8 BOM if exported from Excel, then normalize header names
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
            $normalizedHeaders = array_map(fn($h) => strtolower(trim((string) $h)), $headers);

            if ($normalizedHeaders !== self::EXPECTED_HEADERS) {
                $expected = implode(', ', self::EXPECTED_HEADERS);
                throw new InvalidArgumentException("Invalid CSV headers. Expected: {$expected}");
            }

            // Check that at least 1 valid data row exists after the header
            $hasDataRow = false;
            while (($row = fgetcsv($handle, escape: '')) !== false) {
                if ($row !== [null] && count(array_filter($row, fn($v) => trim((string) $v) !== '')) > 0) {
                    $hasDataRow = true;
                    break;
                }
            }

            if (!$hasDataRow) {
                throw new InvalidArgumentException("CSV file contains headers but no data rows.");
            }
        } finally {
            fclose($handle);
        }
    }
}
