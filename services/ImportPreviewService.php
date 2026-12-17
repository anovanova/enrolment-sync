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
                    starts_at,
                    ends_at,
                    status_row,
                    source_updated_at,
                    notes,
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
                    :starts_at,
                    :ends_at,
                    :status_row,
                    :source_updated_at,
                    :notes,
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
                    'status' => $row['status'] ?? null,
                    'starts_at' => $row['starts_at'] ?? null,
                    'ends_at' => $row['ends_at'] ?? null,
                    'status_row' => $action,
                    'source_updated_at' => $row['source_updated_at'] ?? null,
                    'notes' => $row['notes'] ?? null,
                    'reason_code' => $reason,
                    'changes' => json_encode($changes),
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

    public function applyImport(int $importId): array
    {
        try {
            $this->pdo->beginTransaction();

            // Lock the import job to prevent concurrent applications.
            $jobStmt = $this->pdo->prepare("
                SELECT id, status
                FROM import_jobs
                WHERE id = :id
                FOR UPDATE
            ");

            $jobStmt->execute(['id' => $importId]);

            $job = $jobStmt->fetch(PDO::FETCH_ASSOC);

            if (!$job) {
                throw new RuntimeException('Import not found.');
            }

            if ($job['status'] === 'applied') {
                throw new RuntimeException(
                    'This import has already been applied.'
                );
            }

            // Get all preview rows.
            $rowsStmt = $this->pdo->prepare("
                SELECT *
                FROM import_preview_rows
                WHERE import_id = :import_id
                ORDER BY row_number ASC
            ");

            $rowsStmt->execute(['import_id' => $importId]);

            $rows = $rowsStmt->fetchAll(PDO::FETCH_ASSOC);

            $summary = [
                'total' => count($rows),
                'created' => 0,
                'updated' => 0,
                'unchanged' => 0,
                'skipped' => 0,
                'conflicts' => 0
            ];

            // Prepare insert statement.
            // ON CONFLICT prevents duplicate email records.
            $insertStmt = $this->pdo->prepare("
                INSERT INTO enrolments (
                    email,
                    first_name,
                    last_name,
                    course_code,
                    role,
                    starts_at,
                    ends_at,
                    status,
                    source_updated_at,
                    notes
                )
                VALUES (
                    :email,
                    :first_name,
                    :last_name,
                    :course_code,
                    :role,
                    :starts_at,
                    :ends_at,
                    :status,
                    :source_updated_at,
                    :notes
                )
                ON CONFLICT (email) DO NOTHING
                RETURNING id
            ");

            // Update only when the incoming source_updated_at is newer.
            $updateStmt = $this->pdo->prepare("
                UPDATE enrolments
                SET
                    first_name = :first_name,
                    last_name = :last_name,
                    course_code = :course_code,
                    role = :role,
                    starts_at = :starts_at,
                    ends_at = :ends_at,
                    status = :status,
                    source_updated_at = :source_updated_at,
                    notes = :notes
                WHERE email = :email
                AND source_updated_at < :source_updated_at
                RETURNING id
            ");

            // Update the preview row with its actual apply result.
            $resultStmt = $this->pdo->prepare("
                UPDATE import_preview_rows
                SET
                    apply_status = :apply_status,
                    apply_reason = :apply_reason,
                    applied_at = CURRENT_TIMESTAMP
                WHERE import_id = :import_id
                AND row_number = :row_number
            ");

            foreach ($rows as $previewRow) {

                // Skip invalid or conflicting preview rows.
                if (in_array(
                    $previewRow['status'],
                    ['skip', 'conflict'],
                    true
                )) {
                    $applyStatus = 'not_applied';

                    $applyReason = $previewRow['reason_code'];

                    if ($previewRow['status'] === 'skip') {
                        $summary['skipped']++;
                    } else {
                        $summary['conflicts']++;
                    }
                } else {

                    $params = [
                        'email' => $previewRow['email'],
                        'first_name' => $previewRow['first_name'],
                        'last_name' => $previewRow['last_name'],
                        'course_code' => $previewRow['course_code'],
                        'role' => $previewRow['role'],
                        'starts_at' => $previewRow['starts_at'],
                        'ends_at' => $previewRow['ends_at'],
                        'status' => $previewRow['status'],
                        'source_updated_at' => $previewRow['source_updated_at'],
                        'notes' => $previewRow['notes'] ?? null
                    ];

                    // First, attempt to create a new enrolment.
                    $insertStmt->execute($params);

                    $insertedId = $insertStmt->fetchColumn();

                    if ($insertedId !== false) {

                        $applyStatus = 'created';
                        $applyReason = 'new_email';

                        $summary['created']++;

                    } else {

                        // Email already exists.
                        // Update only if the incoming timestamp is newer.
                        $updateStmt->execute($params);

                        $updatedId = $updateStmt->fetchColumn();

                        if ($updatedId !== false) {

                            $applyStatus = 'updated';
                            $applyReason = 'newer_source';

                            $summary['updated']++;

                        } else {

                            // Incoming source_updated_at is equal or older.
                            $applyStatus = 'unchanged';
                            $applyReason = 'source_not_newer';

                            $summary['unchanged']++;
                        }
                    }
                }

                $resultStmt->execute([
                    'apply_status' => $applyStatus,
                    'apply_reason' => $applyReason,
                    'import_id' => $importId,
                    'row_number' => $previewRow['row_number']
                ]);
            }

            // Mark the import as applied.
            $updateJobStmt = $this->pdo->prepare("
                UPDATE import_jobs
                SET
                    status = 'applied',
                    applied_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ");

            $updateJobStmt->execute(['id' => $importId]);

            $this->pdo->commit();

            return [
                'import_id' => $importId,
                'status' => 'applied',
                'summary' => $summary
            ];

        } catch (Throwable $e) {

            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            throw $e;
        }
    }
}