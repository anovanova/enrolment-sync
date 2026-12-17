<?php

declare(strict_types=1);

class Database
{
    private PDO $pdo;

    public function __construct()
    {
        $host = getenv('DB_HOST') ?: 'localhost';
        $port = getenv('DB_PORT') ?: '5432';
        $database = getenv('DB_NAME') ?: 'db';
        $username = getenv('DB_USER') ?: 'postgres';
        $password = getenv('DB_PASSWORD') ?: '';

        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            $host,
            $port,
            $database
        );

        $this->pdo = new PDO(
            $dsn,
            $username,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    }

    public function getConnection(): PDO
    {
        return $this->pdo;
    }

    public function createSchema(): void
    {
        $sql = "
            CREATE TABLE IF NOT EXISTS enrolments (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                email VARCHAR(255) NOT NULL,
                first_name VARCHAR(255) NOT NULL,
                last_name VARCHAR(255) NOT NULL,
                course_code VARCHAR(100) NOT NULL,
                role VARCHAR(100) NOT NULL,
                starts_at TIMESTAMP NOT NULL,
                ends_at TIMESTAMP NOT NULL,
                status VARCHAR(50) NOT NULL,
                source_updated_at TIMESTAMP NOT NULL,
                notes TEXT
            );

            CREATE TABLE IF NOT EXISTS import_jobs (
                id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                filename TEXT NOT NULL,
                status TEXT NOT NULL,
                total_rows INTEGER NOT NULL DEFAULT 0,
                created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
            );

            CREATE TABLE IF NOT EXISTS import_preview_rows (
                id BIGSERIAL PRIMARY KEY,
                import_id BIGINT NOT NULL REFERENCES import_jobs(id) ON DELETE CASCADE,
                row_number INTEGER NOT NULL,
                email VARCHAR(255) NOT NULL,
                first_name VARCHAR(255) NOT NULL,
                last_name VARCHAR(255) NOT NULL,
                course_code VARCHAR(100) NOT NULL,
                role VARCHAR(100) NOT NULL,
                starts_at TIMESTAMP NOT NULL,
                ends_at TIMESTAMP NOT NULL,
                status VARCHAR(50) NOT NULL,
                source_updated_at TIMESTAMP NOT NULL,
                notes TEXT,
                status_row TEXT NOT NULL,
                reason_code TEXT,
                changes JSONB,
                UNIQUE (import_id, row_number)
            );

            CREATE INDEX IF NOT EXISTS idx_preview_import_status_row
                ON import_preview_rows(import_id, status_row, row_number);
            CREATE INDEX IF NOT EXISTS idx_preview_import_row
                ON import_preview_rows(import_id, row_number);

            ALTER TABLE import_preview_rows
            ADD COLUMN IF NOT EXISTS apply_status VARCHAR(50),
            ADD COLUMN IF NOT EXISTS apply_reason VARCHAR(100),
            ADD COLUMN IF NOT EXISTS applied_at TIMESTAMP WITH TIME ZONE;

            ALTER TABLE import_jobs
            ADD COLUMN IF NOT EXISTS applied_at TIMESTAMP WITH TIME ZONE;

            ALTER TABLE enrolments
            ADD CONSTRAINT unique_enrolled UNIQUE (email);
        ";

        $this->pdo->exec($sql);
    }
}