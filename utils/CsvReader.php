<?php

declare(strict_types=1);

class CsvReader
{
    public function read(string $filePath): array
    {

        $file = fopen($filePath, 'r');

        $headers = fgetcsv($file, escape: '');

        $headers = array_map(
            fn($header) => strtolower(trim($header)),
            $headers
        );

        $rows = [];

        while (($data = fgetcsv($file, escape: '')) !== false) {
            if (count($data) === 1 && trim($data[0]) === '') {
                continue;
            }

            $row = [];

            foreach ($headers as $index => $header) {
                $row[$header] = $data[$index] ?? null;
            }

            $rows[] = $row;
        }

        fclose($file);

        return $rows;
    }
}