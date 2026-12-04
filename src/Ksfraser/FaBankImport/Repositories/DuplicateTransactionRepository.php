<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Repositories;

use DateTimeImmutable;
use InvalidArgumentException;
use ksfraser\CommonDb\Adapter\FaDbAdapter;
use ksfraser\CommonDb\Contract\DbConnectionInterface;
use Ksfraser\FaBankImport\Import\Exceptions\EntityNotFoundException;
use Ksfraser\FaBankImport\Import\Services\Review\DTOs\QueryFilters;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;

/**
 * Database-backed duplicate transaction repository.
 *
 * Uses DbConnectionInterface so FrontAccounting runs on FaDbAdapter (native
 * db_* calls) while tests can use PdoDbAdapter. Table names are qualified here
 * with TB_PREF (falling back to 0_) and the adapter is constructed without a
 * prefix so no table is double-prefixed.
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class DuplicateTransactionRepository implements IDuplicateTransactionRepository
{
    /** @var DbConnectionInterface */
    private $db;

    /** @var string */
    private $tableName;

    /** @var string */
    private $auditTableName;

    /**
     * @param DbConnectionInterface|null $db
     * @param string|null $tableName
     * @param string|null $auditTableName
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function __construct(
        ?DbConnectionInterface $db = null,
        ?string $tableName = null,
        ?string $auditTableName = null
    ) {
        $prefix = defined('TB_PREF') ? TB_PREF : '0_';

        $this->db = $db ?? new FaDbAdapter();
        $this->tableName = $tableName ?? $prefix . 'bi_transactions_dupe';
        $this->auditTableName = $auditTableName ?? $prefix . 'bi_posting_audit_log';
    }

    /**
     * @param DuplicateTransaction $entity
     * @return int
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function save(DuplicateTransaction $entity): int
    {
        $data = $entity->toArray();
        $duplicateId = isset($data['duplicate_id']) ? (int) $data['duplicate_id'] : 0;

        if ($duplicateId > 0) {
            $this->update($entity);

            return $duplicateId;
        }

        unset($data['duplicate_id']);

        $columns = array_keys($data);
        $params = array_values($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));

        $this->db->executeUpdate(
            'INSERT INTO ' . $this->tableName
            . ' (' . implode(', ', $columns) . ')'
            . ' VALUES (' . $placeholders . ')',
            $params
        );

        return $this->db->lastInsertId();
    }

    /**
     * @param int $id
     * @return DuplicateTransaction
     * @throws EntityNotFoundException
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function findById(int $id): DuplicateTransaction
    {
        $row = $this->db->fetchAssoc(
            'SELECT * FROM ' . $this->tableName . ' WHERE duplicate_id = ? LIMIT 1',
            [$id]
        );

        if ($row === null) {
            throw EntityNotFoundException::forDuplicate($id);
        }

        return DuplicateTransaction::fromDatabaseRow($row);
    }

    /**
     * @param DuplicateTransaction $entity
     * @return void
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function update(DuplicateTransaction $entity): void
    {
        $data = $entity->toArray();
        $duplicateId = isset($data['duplicate_id']) ? (int) $data['duplicate_id'] : 0;

        if ($duplicateId <= 0) {
            throw new InvalidArgumentException('Cannot update a duplicate without an id');
        }

        unset($data['duplicate_id'], $data['created_at']);

        $assignments = [];
        foreach (array_keys($data) as $column) {
            $assignments[] = $column . ' = ?';
        }

        $params = array_values($data);
        $params[] = $duplicateId;

        $this->db->executeUpdate(
            'UPDATE ' . $this->tableName
            . ' SET ' . implode(', ', $assignments)
            . ' WHERE duplicate_id = ?',
            $params
        );
    }

    /**
     * @param QueryFilters $filters
     * @return DuplicateTransaction[]
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function findPendingWithFilters(QueryFilters $filters): array
    {
        $params = [];
        $where = $this->buildFilterClause($filters, $params);

        $sql = 'SELECT * FROM ' . $this->tableName
            . ' WHERE ' . $where
            . ' ORDER BY created_at ASC, duplicate_id ASC'
            . ' LIMIT ? OFFSET ?';

        $params[] = $filters->perPage;
        $params[] = $filters->calculateOffset();

        $rows = $this->db->fetchAll($sql, $params);

        $duplicates = [];
        foreach ($rows as $row) {
            $duplicates[] = DuplicateTransaction::fromDatabaseRow($row);
        }

        return $duplicates;
    }

    /**
     * @param QueryFilters $filters
     * @return int
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function countPendingWithFilters(QueryFilters $filters): int
    {
        $params = [];
        $where = $this->buildFilterClause($filters, $params);

        return (int) $this->db->fetchScalar(
            'SELECT COUNT(*) FROM ' . $this->tableName . ' WHERE ' . $where,
            $params,
            0
        );
    }

    /**
     * @param int $limit
     * @return DuplicateTransaction[]
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function findApprovedForPosting(int $limit): array
    {
        $limit = max(1, $limit);
        $rows = $this->db->fetchAll(
            'SELECT * FROM ' . $this->tableName
            . ' WHERE decision_status = ?'
            . ' ORDER BY decided_at ASC, duplicate_id ASC'
            . ' LIMIT ?',
            [DuplicateTransaction::STATUS_APPROVED, $limit]
        );

        $duplicates = [];
        foreach ($rows as $row) {
            $duplicates[] = DuplicateTransaction::fromDatabaseRow($row);
        }

        return $duplicates;
    }

    /**
     * @param int $duplicateId
     * @return array<int, array<string, mixed>>
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function getAuditHistory(int $duplicateId): array
    {
        return $this->db->fetchAll(
            'SELECT duplicate_id, posting_status AS posted_status, main_transaction_id,'
            . ' message AS error_message, retry_count, posted_at'
            . ' FROM ' . $this->auditTableName
            . ' WHERE duplicate_id = ?'
            . ' ORDER BY posted_at DESC, audit_id DESC',
            [$duplicateId]
        );
    }

    /**
     * @param int $transactionId
     * @param string $newStatus
     * @param string $decidedBy
     * @param DateTimeImmutable $decidedAt
     * @param string|null $reason
     * @param string|null $notes
     * @param int|null $mainTransactionId Main bi_transactions row created by posting
     * @return void
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function auditDecision(
        int $transactionId,
        string $newStatus,
        string $decidedBy,
        DateTimeImmutable $decidedAt,
        ?string $reason,
        ?string $notes,
        ?int $mainTransactionId = null
    ): void {
        $duplicate = $this->findById($transactionId);
        $message = $reason !== null && $reason !== '' ? $reason : $notes;

        $this->db->executeUpdate(
            'INSERT INTO ' . $this->auditTableName
            . ' (duplicate_id, transaction_code, posting_status, actor, message, retry_count, posted_at, main_transaction_id)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $transactionId,
                $duplicate->getTransactionCode(),
                $newStatus,
                $decidedBy,
                $message,
                0,
                $decidedAt->format('Y-m-d H:i:s'),
                $mainTransactionId,
            ]
        );
    }

    /**
     * @param QueryFilters $filters
     * @param array<int, mixed> $params
     * @return string
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function buildFilterClause(QueryFilters $filters, array &$params): string
    {
        $clauses = ['decision_status = ?'];
        $params[] = $filters->status ?? DuplicateTransaction::STATUS_PENDING;

        if ($filters->startDate !== null) {
            $clauses[] = 'trans_date >= ?';
            $params[] = $filters->startDate;
        }

        if ($filters->endDate !== null) {
            $clauses[] = 'trans_date <= ?';
            $params[] = $filters->endDate;
        }

        if ($filters->minAmount !== null) {
            $clauses[] = 'amount >= ?';
            $params[] = $filters->minAmount;
        }

        if ($filters->maxAmount !== null) {
            $clauses[] = 'amount <= ?';
            $params[] = $filters->maxAmount;
        }

        if ($filters->minConfidence !== null) {
            $clauses[] = 'confidence_score >= ?';
            $params[] = $filters->minConfidence;
        }

        if ($filters->accountCode !== null) {
            $clauses[] = 'bank_code = ?';
            $params[] = $filters->accountCode;
        }

        if ($filters->searchTerm !== null && $filters->searchTerm !== '') {
            $clauses[] = '(transaction_code LIKE ? OR counterparty_name LIKE ?)';
            $term = '%' . $filters->searchTerm . '%';
            $params[] = $term;
            $params[] = $term;
        }

        return implode(' AND ', $clauses);
    }
}
