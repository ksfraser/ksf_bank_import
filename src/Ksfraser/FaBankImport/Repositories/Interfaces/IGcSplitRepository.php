<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Repositories\Interfaces;

use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcSplitRow;

/**
 * Interface for GC split repository
 *
 * Defines the contract for querying GnuCash split-level staging data
 * (bi_gc_splits) and GC account-to-FA GL account mappings
 * (bi_gc_account_mapping).
 *
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
interface IGcSplitRepository
{
    /**
     * Find all splits for a given transaction code, ordered by line_no.
     *
     * @param string $transactionCode
     * @return GcSplitRow[]
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function findSplitsByTransactionCode(string $transactionCode): array;

    /**
     * Find all splits across multiple transaction codes, grouped by code.
     *
     * @param string[] $transactionCodes
     * @return array<string, GcSplitRow[]> transaction_code => splits
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function findSplitsByTransactionCodes(array $transactionCodes): array;

    /**
     * Find all transaction codes that have GC splits staged (i.e. GC imports).
     *
     * @param int $limit Maximum number of codes to return
     * @return string[]
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function findGcTransactionCodes(int $limit): array;

    /**
     * Resolve the FA GL account for a GC account code via the mapping table.
     * Returns null when no mapping exists.
     *
     * @param string $gcAccountCode
     * @return string|null
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function resolveFaGlAccount(string $gcAccountCode): ?string;

    /**
     * Resolve FA GL accounts for multiple GC account codes at once.
     *
     * @param string[] $gcAccountCodes
     * @return array<string, string|null> gc_account_code => fa_gl_account
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function resolveFaGlAccounts(array $gcAccountCodes): array;

    /**
     * Mark a split as having its FA GL account resolved.
     *
     * @param int $gcSplitId
     * @param string $faGlAccount
     * @return void
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function setFaGlAccount(int $gcSplitId, string $faGlAccount): void;

    /**
     * Get all available FA GL accounts from the chart of accounts.
     *
     * @return array<string,string> account_code => account_name
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function getAvailableFaGlAccounts(): array;

    /**
     * Save or update a GC account code → FA GL account mapping.
     *
     * @param string $gcAccountCode
     * @param string $faGlAccount
     * @param bool $autoMatched
     * @param string|null $descriptionMatch
     * @return void
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function saveGcAccountMapping(
        string $gcAccountCode,
        string $faGlAccount,
        bool $autoMatched = false,
        ?string $descriptionMatch = null
    ): void;
}
