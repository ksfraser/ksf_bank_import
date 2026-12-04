<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Repositories;

use InvalidArgumentException;
use ksfraser\CommonDb\Adapter\FaDbAdapter;
use ksfraser\CommonDb\Contract\DbConnectionInterface;
use Ksfraser\FaBankImport\Repositories\Interfaces\ITransactionRepository;

/**
 * Database-backed repository for the main bi_transactions table.
 *
 * Returns stdClass rows because TransactionPostingService reads properties
 * (id) rather than array offsets. Uses positional placeholders to stay safe
 * with FaDbAdapter's literal placeholder substitution.
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class PostingTransactionRepository implements ITransactionRepository
{
    /** @var DbConnectionInterface */
    private $db;

    /** @var string */
    private $tableName;

    /**
     * @param DbConnectionInterface|null $db
     * @param string|null $tableName
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function __construct(?DbConnectionInterface $db = null, ?string $tableName = null)
    {
        $prefix = defined('TB_PREF') ? TB_PREF : '0_';

        $this->db = $db ?? new FaDbAdapter();
        $this->tableName = $tableName ?? $prefix . 'bi_transactions';
    }

    /**
     * @param array<string, mixed> $entity
     * @return int
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function create($entity): int
    {
        if (!is_array($entity) || $entity === []) {
            throw new InvalidArgumentException('Transaction data must be a non-empty array');
        }

        $columns = array_keys($entity);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));

        $this->db->executeUpdate(
            'INSERT INTO ' . $this->tableName
            . ' (' . implode(', ', $columns) . ')'
            . ' VALUES (' . $placeholders . ')',
            array_values($entity)
        );

        return $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $entity
     * @return bool
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function update($entity): bool
    {
        if (!is_array($entity) || !isset($entity['id'])) {
            throw new InvalidArgumentException('Transaction data must contain an id');
        }

        $id = (int) $entity['id'];
        unset($entity['id']);

        if ($id <= 0 || $entity === []) {
            throw new InvalidArgumentException('Transaction update requires a positive id and data');
        }

        $assignments = [];
        foreach (array_keys($entity) as $column) {
            $assignments[] = $column . ' = ?';
        }

        $params = array_values($entity);
        $params[] = $id;

        return $this->db->executeUpdate(
            'UPDATE ' . $this->tableName
            . ' SET ' . implode(', ', $assignments)
            . ' WHERE id = ?',
            $params
        ) > 0;
    }

    /**
     * @param int $id
     * @return bool
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function delete(int $id): bool
    {
        return $this->db->executeUpdate(
            'DELETE FROM ' . $this->tableName . ' WHERE id = ?',
            [$id]
        ) > 0;
    }

    /**
     * @param int $id
     * @return object|null
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function findById(int $id): ?object
    {
        $row = $this->db->fetchAssoc(
            'SELECT * FROM ' . $this->tableName . ' WHERE id = ? LIMIT 1',
            [$id]
        );

        return $row === null ? null : (object) $row;
    }

    /**
     * @param string $code
     * @return object|null
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function findByCode(string $code): ?object
    {
        $row = $this->db->fetchAssoc(
            'SELECT * FROM ' . $this->tableName . ' WHERE transactionCode = ? LIMIT 1',
            [$code]
        );

        return $row === null ? null : (object) $row;
    }
}
