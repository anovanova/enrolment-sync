<?php

declare(strict_types=1);

class ReasonCodes
{
    public function validate(array $row): ?string
    {
        // Invalid email
        if (
            empty($row['email']) ||
            !filter_var($row['email'], FILTER_VALIDATE_EMAIL)
        ) {
            return 'invalid_email';
        }

        // Missing fields
        $requiredFields = [
            'first_name',
            'last_name',
            'course_code',
            'role',
            'starts_at',
            'ends_at',
            'status',
            'source_updated_at'
        ];

        foreach ($requiredFields as $field) {
            if (empty($row[$field])) {
                return 'missing_field';
            }
        }

        // Invalid dates
        if (
            $row['starts_at'] === null ||
            $row['ends_at'] === null ||
            $row['source_updated_at'] === null
        ) {
            return 'bad_date';
        }

        // End date before start date
        if ($row['ends_at'] < $row['starts_at']) {
            return 'ends_before_start';
        }

        return null;
    }
    
    public function check(array $rows, array &$results): void
    {
        $groups = [];

        // Group by email + course
        foreach ($rows as $index => $row) {
            $key = $row['email'] . '|' . $row['course_code'];

            $groups[$key][] = [
                'index' => $index,
                'row' => $row
            ];
        }

        foreach ($groups as $group) {

            // Identify role conflicts
            $roles = array_unique(
                array_column(
                    array_map(
                        fn($item) => ['role' => $item['row']['role']],
                        $group
                    ),
                    'role'
                )
            );

            if (count($roles) > 1) {

                foreach ($group as $item) {
                    $results[$item['index']] = [
                        'action' => 'conflict',
                        'reason' => 'role_conflict_in_file',
                        'row_index' => $item['index'] + 2,
                        'row' => $item['row']
                    ];
                }

                continue;
            }

            // Sort by original file order
            usort($group, fn($a, $b) => $a['index'] <=> $b['index']);

            $seenDates = [];
            $latestSourceDate = null;

            foreach ($group as $item) {

                $index = $item['index'];
                $row = $item['row'];

                $sourceDate = $row['source_updated_at'];

                // Exact duplicate: same source_updated_at
                if (isset($seenDates[$sourceDate])) {

                    $results[$index] = [
                        'action' => 'skip',
                        'reason' => 'duplicate_in_file',
                        'row_index' => $index + 2,
                        'row' => $row
                    ];

                    continue;
                }

                // Stale source: older than previously encountered source
                if (
                    $latestSourceDate !== null &&
                    $sourceDate < $latestSourceDate
                ) {

                    $results[$index] = [
                        'action' => 'skip',
                        'reason' => 'stale_source',
                        'row_index' => $index + 2,
                        'row' => $row
                    ];

                    $seenDates[$sourceDate] = true;

                    continue;
                }

                // Valid row
                $results[$index] = [
                    'action' => 'ok',
                    'reason' => null,
                    'row_index' => $index + 2,
                    'row' => $row
                ];

                $seenDates[$sourceDate] = true;

                // Update latest source date
                if (
                    $latestSourceDate === null ||
                    $sourceDate > $latestSourceDate
                ) {
                    $latestSourceDate = $sourceDate;
                }
            }
        }
    }
}