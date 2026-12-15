<?php

declare(strict_types=1);

class DataNormalizer
{
    public function normalizeString(?string $value): string
    {
        if ($value === null) {
            return '';
        }

        $value = preg_replace('/^\xEF\xBB\xBF/', '', $value);
        $value = trim($value);
        $value = preg_replace('/\s+/', ' ', $value);

        return $value;
    }

    public function normalizeEmail(?string $email): string
    {
        return strtolower($this->normalizeString($email));
    }

    public function normalizeCourseCode(?string $course): string
    {
        return strtoupper($this->normalizeString($course));
    }

    public function normalizeRole(?string $role): string
    {
        return strtolower($this->normalizeString($role));
    }

    public function normalizeDateTime(?string $datetime): ?string
    {
        $datetime = $this->normalizeString($datetime);

        if ($datetime === '') {
            return null;
        }

        try {
            $parsed = new DateTime($datetime);

            return $parsed->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return null;
        }
    }

    public function normalizeRow(array $row): array
    {
        return [
            'email' => $this->normalizeEmail($row['email'] ?? null),
            'course_code' => $this->normalizeCourseCode($row['course_code'] ?? null),
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'role' => $this->normalizeRole($row['role'] ?? null),
            'starts_at' => $this->normalizeDateTime($row['starts_at'] ?? null),
            'ends_at' => $this->normalizeDateTime($row['ends_at'] ?? null),
            'status' => $this->normalizeString($row['status'] ?? null),
            'source_updated_at' => $this->normalizeDateTime(
                $row['source_updated_at'] ?? null
            ),
            'notes' => $row['notes'] ?? null,
        ];
    }
}