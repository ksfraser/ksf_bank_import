<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Repositories;

use ksfraser\CommonDb\Adapter\FaDbAdapter;
use ksfraser\CommonDb\Contract\DbConnectionInterface;
use Ksfraser\FaBankImport\Import\Exceptions\EntityNotFoundException;

/**
 * Database-backed archive for rejected/investigation duplicates.
 *
 * Archive rows are keyed by duplicate_id. Re-archiving the same duplicate
 * updates the existing snapshot instead of creating a second row, which keeps
 * the unique archive constraint satisfied and makes retries idempotent.
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class ArchiveRepository
{
    /** @var DbConnectionInterface */
    private $db;

    /** @var string */
    private $duplicateTableName;

    /** @var string */
    private $archiveTableName;

    /**
     * @param DbConnectionInterface|null $db
     * @param string|null $duplicateTableName
     * @param string|null $archiveTableName
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function __construct(
        ?DbConnectionInterface $db = null,
        ?string $duplicateTableName = null,
        ?string $archiveTableName = null
    ) {
        $prefix = defined('TB_PREF') ? TB_PREF : '0_';

        $this->db = $db ?? new FaDbAdapter();
        $this->duplicateTableName = $duplicateTableName ?? $prefix . 'bi_transactions_dupe';
        $this->archiveTableName = $archiveTableName ?? $prefix . 'bi_transactions_rejected_archive';
    }

    /**
     * @param int $duplicateId
     * @param string $status
     * @param string $reason
     * @param string $archivedBy
     * @return void
     * @throws EntityNotFoundException
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function archive(
        int $duplicateId,
        string $status,
        string $reason,
        string $archivedBy
    ): void {
        $duplicate = $this->db->fetchAssoc(
            'SELECT * FROM ' . $this->duplicateTableName . ' WHERE duplicate_id = ? LIMIT 1',
            [$duplicateId]
        );

        if ($duplicate === null) {
            throw EntityNotFoundException::forDuplicate($duplicateId);
        }

        $snapshot = json_encode($duplicate);
        $snapshot = $snapshot === false ? '{}' : $snapshot;
        $notes = $status === 'INVESTIGATE' ? $reason : null;
        $archivedAt = date('Y-m-d H:i:s');

        $existing = $this->db->fetchAssoc(
            'SELECT archive_id FROM ' . $this->archiveTableName . ' WHERE duplicate_id = ? LIMIT 1',
            [$duplicateId]
        );

        if ($existing !== null) {
            $this->db->executeUpdate(
                'UPDATE ' . $this->archiveTableName
                . ' SET transaction_code = ?, status = ?, reason = ?, notes = ?,'
                . ' snapshot_json = ?, archived_by = ?, archived_at = ?'
                . ' WHERE duplicate_id = ?',
                [
                    $duplicate['transaction_code'],
                    $status,
                    $reason,
                    $notes,
                    $snapshot,
                    $archivedBy,
                    $archivedAt,
                    $duplicateId,
                ]
            );

            return;
        }

        $this->db->executeUpdate(
            'INSERT INTO ' . $this->archiveTableName
            . ' (duplicate_id, transaction_code, status, reason, notes, snapshot_json, archived_by, archived_at)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $duplicateId,
                $duplicate['transaction_code'],
                $status,
                $reason,
                $notes,
                $snapshot,
                $archivedBy,
                $archivedAt,
            ]
        );
    }

    /**
     * @param string $status
     * @return int
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function countByStatus(string $status): int
    {
        return (int) $this->db->fetchScalar(
            'SELECT COUNT(*) FROM ' . $this->archiveTableName . ' WHERE status = ?',
            [$status],
            0
        );
    }

    /**
     * @param array<string, mixed> $filters
     * @param int $page
     * @param int $perPage
     * @return array<string, mixed>
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function findArchived(array $filters, int $page = 1, int $perPage = 25): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(100, $perPage));
        $clauses = [];
        $params = [];

        if (isset($filters['status']) && $filters['status'] !== '') {
            $clauses[] = 'status = ?';
            $params[] = $filters['status'];
        }

        if (isset($filters['date_from']) && $filters['date_from'] !== '') {
            $clauses[] = 'archived_at >= ?';
            $params[] = $filters['date_from'];
        }

        if (isset($filters['date_to']) && $filters['date_to'] !== '') {
            $clauses[] = 'archived_at <= ?';
            $params[] = $filters['date_to'];
        }

        $where = $clauses === [] ? '1 = 1' : implode(' AND ', $clauses);
        $total = (int) $this->db->fetchScalar(
            'SELECT COUNT(*) FROM ' . $this->archiveTableName . ' WHERE ' . $where,
            $params,
            0
        );

        $listParams = $params;
        $listParams[] = $perPage;
        $listParams[] = ($page - 1) * $perPage;

        $rows = $this->db->fetchAll(
            'SELECT * FROM ' . $this->archiveTableName
            . ' WHERE ' . $where
            . ' ORDER BY archived_at DESC, archive_id DESC'
            . ' LIMIT ? OFFSET ?',
            $listParams
        );

        return [
            'items' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * @param int $archiveId
     * @return array<string, mixed>|null
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function findById(int $archiveId): ?array
    {
        return $this->db->fetchAssoc(
            'SELECT * FROM ' . $this->archiveTableName . ' WHERE archive_id = ? LIMIT 1',
            [$archiveId]
        );
    }
}
