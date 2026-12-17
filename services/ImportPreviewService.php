<?php

class ImportPreviewService
{
    private PDO $pdo;
    private DataCheckerService $dataChecker;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->dataChecker = new DataCheckerService();
    }

    /**
     * Process CSV and generate import preview.
     */
    public function createPreview(string $filePath): int
    {
        if (!file_exists($filePath)) {
            throw new RuntimeException("CSV file not found.");
        }

        $filename = basename($filePath);

        // Step 1: Classify CSV rows using DataCheckerService.
        $results = $this->dataChecker->import($filePath);

        $this->pdo->beginTransaction();

        try {
            // Step 2: Create import job.
            $jobId = $this->createImportJob($filename);

            // Step 3: Prepare database queries.
            $findEnrolment = $this->pdo->prepare("
                SELECT *
                FROM enrolments
                WHERE email = :email
                LIMIT 1
            ");

            $insertPreview = $this->pdo->prepare("
                INSERT INTO import_preview_rows (
                    import_id,
                    row_number,
                    email,
                    course_code,
                    first_name,
                    last_name,
                    role,
                    status,
                    reason_code,
                    changes
                )
                VALUES (
                    :import_id,
                    :row_number,
                    :email,
                    :course_code,
                    :first_name,
                    :last_name,
                    :role,
                    :status,
                    :reason_code,
                    CAST(:changes AS JSONB)
                )
            ");

            // Step 4: Process classified rows.
            foreach ($results as $result) {
                $row = $result['row'];

                $action = $result['action'];
                $reason = $result['reason'];

                $changes = [];

                // Rows already classified as skip/conflict
                // should not be compared against the database.
                if ($action === 'ok') {
                    $findEnrolment->execute([
                        'email' => $row['email'],
                    ]);

                    $existing = $findEnrolment->fetch(PDO::FETCH_ASSOC);

                    if (!$existing) {
                        $action = 'create';
                    } else {
                        $changes = $this->compareRows(
                            $existing,
                            $row
                        );

                        $action = empty($changes)
                            ? 'unchanged'
                            : 'update';
                    }
                }

                // Step 5: Save preview result.
                $insertPreview->execute([
                    'import_id' => $jobId,
                    'row_number' => $result['row_index'],
                    'email' => $row['email'] ?? null,
                    'course_code' => $row['course_code'] ?? null,
                    'first_name' => $row['first_name'] ?? null,
                    'last_name' => $row['last_name'] ?? null,
                    'role' => $row['role'] ?? null,
                    'status' => $action,
                    'reason_code' => $reason,
                    'changes' => json_encode($changes)
                ]);
            }

            // Step 6: Update import job status.
            $updateJob = $this->pdo->prepare("
                UPDATE import_jobs
                SET status = 'preview_completed',
                    total_rows = :total_rows
                WHERE id = :id
            ");

            $updateJob->execute([
                'total_rows' => count($results),
                'id' => $jobId
            ]);

            $this->pdo->commit();

            return $jobId;

        } catch (Throwable $e) {
            $this->pdo->rollBack();

            throw $e;
        }
    }

    /**
     * Create an import job.
     */
    private function createImportJob(string $filename): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO import_jobs (filename, status)
            VALUES (:filename, 'processing')
            RETURNING id
        ");

        $stmt->execute([
            'filename' => $filename
        ]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Compare incoming CSV row with existing enrolment.
     */
    private function compareRows(
        array $existing,
        array $incoming
    ): array {
        $fields = [
            'first_name',
            'last_name',
            'role',
            'starts_at',
            'ends_at',
            'status',
            'source_updated_at',
            'notes'
        ];

        $changes = [];

        foreach ($fields as $field) {
            $oldValue = $existing[$field] ?? null;
            $newValue = $incoming[$field] ?? null;

            if ($oldValue != $newValue) {
                $changes[$field] = [
                    'old' => $oldValue,
                    'new' => $newValue
                ];
            }
        }

        return $changes;
    }

    /**
     * Retrieve paginated preview rows.
     */
    public function getPreview(
        int $importId,
        int $page = 1,
        int $limit = 50,
        string $status = 'all'
    ): array {
        $page = max(1, $page);
        $limit = min(100, max(1, $limit));

        $offset = ($page - 1) * $limit;

        $params = [
            'import_id' => $importId
        ];

        $where = 'WHERE import_id = :import_id';

        if ($status !== 'all') {
            $where .= ' AND status = :status';
            $params['status'] = $status;
        }

        // Total matching rows.
        $countStmt = $this->pdo->prepare("
            SELECT COUNT(*)
            FROM import_preview_rows
            $where
        ");

        $countStmt->execute($params);

        $total = (int) $countStmt->fetchColumn();

        // Paginated rows.
        $stmt = $this->pdo->prepare("
            SELECT *
            FROM import_preview_rows
            $where
            ORDER BY row_number ASC
            LIMIT :limit OFFSET :offset
        ");

        foreach ($params as $key => $value) {
            $stmt->bindValue(":$key", $value);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt->execute();

        return [
            'data' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'total_pages' => (int) ceil($total / $limit)
            ]
        ];
    }

    /**
     * Retrieve preview summary.
     */
    public function getSummary(int $importId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                status,
                COUNT(*) AS total
            FROM import_preview_rows
            WHERE import_id = :import_id
            GROUP BY status
        ");

        $stmt->execute([
            'import_id' => $importId
        ]);

        $summary = [
            'total' => 0,
            'create' => 0,
            'update' => 0,
            'unchanged' => 0,
            'skip' => 0,
            'conflict' => 0
        ];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $status = $item['status'];
            $count = (int) $item['total'];

            $summary[$status] = $count;
            $summary['total'] += $count;
        }

        return $summary;
    }
}