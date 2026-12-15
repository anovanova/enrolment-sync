<?php

class DataCheckerService
{
    private CsvReader $csvReader;
    private DataNormalizer $normalizer;
    private ReasonCodes $reasonCodes;

    public function __construct()
    {
        $this->csvReader = new CsvReader();
        $this->normalizer = new DataNormalizer();
        $this->reasonCodes = new ReasonCodes();
    }

    public function import(string $filePath): array
    {
        $rawRows = $this->csvReader->read($filePath);

        $normalizedRows = [];
        $results = [];

        // Step 1: Normalize and validate
        foreach ($rawRows as $index => $rawRow) {

            $row = $this->normalizer->normalizeRow($rawRow);

            $normalizedRows[$index] = $row;

            $reason = $this->reasonCodes->validate($row);

            if ($reason !== null) {
                $results[$index] = [
                    'action' => 'skip',
                    'reason' => $reason,
                    'row_index' => $index + 2,
                    'row' => $row
                ];
            }
        }

        // Step 2: Filter valid rows
        $validRows = [];

        foreach ($normalizedRows as $index => $row) {
            if (!isset($results[$index])) {
                $validRows[$index] = $row;
            }
        }

        // Step 3: Duplicate and role conflict checks
        $this->reasonCodes->check($validRows, $results);

        // Step 4: Preserve original row order
        ksort($results);

        return array_values($results);
    }
}