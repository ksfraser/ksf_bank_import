<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Repositories;

use ksfraser\CommonDb\Adapter\FaDbAdapter;
use ksfraser\CommonDb\Contract\DbConnectionInterface;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcSplitRow;
use Ksfraser\FaBankImport\Repositories\Interfaces\IGcSplitRepository;

/**
 * Database-backed GC split repository.
 *
 * Queries bi_gc_splits (split-level GnuCash staging) and
 * bi_gc_account_mapping (GC account code to FA GL account mapping).
 *
 * Uses DbConnectionInterface so FrontAccounting runs on FaDbAdapter (native
 * db_* calls) while tests can use PdoDbAdapter. Table names are qualified
 * with TB_PREF (falling back to 0_) and the adapter is constructed without a
 * prefix so no table is double-prefixed.
 *
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
final class GcSplitRepository implements IGcSplitRepository
{
    /** @var DbConnectionInterface */
    private $db;

    /** @var string */
    private $splitsTable;

    /** @var string */
    private $mappingTable;

    /**
     * @param DbConnectionInterface|null $db
     * @param string|null $splitsTable
     * @param string|null $mappingTable
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function __construct(
        ?DbConnectionInterface $db = null,
        ?string $splitsTable = null,
        ?string $mappingTable = null
    ) {
        $prefix = defined('TB_PREF') ? TB_PREF : '0_';

        $this->db = $db ?? new FaDbAdapter();
        $this->splitsTable = $splitsTable ?? $prefix . 'bi_gc_splits';
        $this->mappingTable = $mappingTable ?? $prefix . 'bi_gc_account_mapping';
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function findSplitsByTransactionCode(string $transactionCode): array
    {
        $rows = $this->db->fetchAll(
            'SELECT * FROM ' . $this->splitsTable
            . ' WHERE transaction_code = ?'
            . ' ORDER BY line_no ASC',
            [$transactionCode]
        );

        return $this->rowsToSplitRows($rows);
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function findSplitsByTransactionCodes(array $transactionCodes): array
    {
        if (empty($transactionCodes)) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($transactionCodes), '?'));

        $rows = $this->db->fetchAll(
            'SELECT * FROM ' . $this->splitsTable
            . ' WHERE transaction_code IN (' . $placeholders . ')'
            . ' ORDER BY transaction_code ASC, line_no ASC',
            $transactionCodes
        );

        $grouped = [];
        foreach ($rows as $row) {
            $code = strval($row['transaction_code']);
            if (!isset($grouped[$code])) {
                $grouped[$code] = [];
            }
            $grouped[$code][] = GcSplitRow::fromArray($row);
        }

        return $grouped;
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function findGcTransactionCodes(int $limit): array
    {
        $rows = $this->db->fetchAll(
            'SELECT DISTINCT transaction_code FROM ' . $this->splitsTable
            . ' ORDER BY transaction_code ASC'
            . ' LIMIT ?',
            [$limit]
        );

        $codes = [];
        foreach ($rows as $row) {
            $codes[] = strval($row['transaction_code']);
        }

        return $codes;
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function resolveFaGlAccount(string $gcAccountCode): ?string
    {
        $row = $this->db->fetchAssoc(
            'SELECT fa_gl_account FROM ' . $this->mappingTable
            . ' WHERE gc_account_code = ? LIMIT 1',
            [$gcAccountCode]
        );

        if ($row === null || !isset($row['fa_gl_account'])) {
            return null;
        }

        $val = strval($row['fa_gl_account']);
        return $val !== '' ? $val : null;
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function resolveFaGlAccounts(array $gcAccountCodes): array
    {
        if (empty($gcAccountCodes)) {
            return [];
        }

        $unique = array_unique($gcAccountCodes);
        $placeholders = implode(', ', array_fill(0, count($unique), '?'));

        $rows = $this->db->fetchAll(
            'SELECT gc_account_code, fa_gl_account FROM ' . $this->mappingTable
            . ' WHERE gc_account_code IN (' . $placeholders . ')',
            array_values($unique)
        );

        $resolved = [];
        foreach ($rows as $row) {
            $code = strval($row['gc_account_code']);
            $gl = $row['fa_gl_account'] !== null ? strval($row['fa_gl_account']) : null;
            $resolved[$code] = ($gl !== null && $gl !== '') ? $gl : null;
        }

        // Ensure every requested code has an entry (null when unmapped)
        foreach ($unique as $code) {
            if (!isset($resolved[$code])) {
                $resolved[$code] = null;
            }
        }

        return $resolved;
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function setFaGlAccount(int $gcSplitId, string $faGlAccount): void
    {
        $this->db->executeUpdate(
            'UPDATE ' . $this->splitsTable
            . ' SET fa_gl_account = ?'
            . ' WHERE gc_split_id = ?',
            [$faGlAccount, $gcSplitId]
        );
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function getAvailableFaGlAccounts(): array
    {
        $prefix = defined('TB_PREF') ? TB_PREF : '0_';

        $rows = $this->db->fetchAll(
            'SELECT account_code, account_name FROM ' . $prefix . 'chart_master'
            . ' ORDER BY account_code ASC'
        );

        $accounts = [];
        if ($rows !== null) {
            foreach ($rows as $row) {
                $code = strval($row['account_code']);
                $name = strval($row['account_name']);
                $accounts[$code] = $name !== '' ? $name : $code;
            }
        }

        return $accounts;
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function saveGcAccountMapping(
        string $gcAccountCode,
        string $faGlAccount,
        bool $autoMatched = false,
        ?string $descriptionMatch = null
    ): void {
        $existing = $this->db->fetchAssoc(
            'SELECT mapping_id FROM ' . $this->mappingTable
            . ' WHERE gc_account_code = ? LIMIT 1',
            [$gcAccountCode]
        );

        $autoMatchedInt = $autoMatched ? 1 : 0;

        if ($existing !== null && isset($existing['mapping_id'])) {
            $this->db->executeUpdate(
                'UPDATE ' . $this->mappingTable
                . ' SET fa_gl_account = ?, auto_matched = ?, description_match = ?'
                . ' WHERE gc_account_code = ?',
                [$faGlAccount, $autoMatchedInt, $descriptionMatch, $gcAccountCode]
            );
        } else {
            $this->db->executeUpdate(
                'INSERT INTO ' . $this->mappingTable
                . ' (gc_account_code, fa_gl_account, auto_matched, description_match)'
                . ' VALUES (?, ?, ?, ?)',
                [$gcAccountCode, $faGlAccount, $autoMatchedInt, $descriptionMatch]
            );
        }
    }

    /**
     * Convert database rows to GcSplitRow objects.
     *
     * @param array<int,array<string,mixed>>|null $rows
     * @return GcSplitRow[]
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function rowsToSplitRows(?array $rows): array
    {
        $splits = [];
        if ($rows === null) {
            return $splits;
        }

        foreach ($rows as $row) {
            $splits[] = GcSplitRow::fromArray($row);
        }

        return $splits;
    }
}
