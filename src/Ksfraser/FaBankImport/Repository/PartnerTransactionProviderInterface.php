<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Repository;

/**
 * Supplies settled bank transactions for partner keyword rebuilding.
 *
 * @package Ksfraser\FaBankImport\Repository
 * @since   1.0.0
 * @BABOK FR-PROC-002 | FR-PROC-014 | BR-PROC-001 | UAT-PROC-001
 */
interface PartnerTransactionProviderInterface
{
    /**
     * Find settled transactions belonging to a partner.
     *
     * Each row contains the partner identity and the combined text fields from
     * which keywords should be extracted.
     *
     * @param int      $partnerId   Partner ID
     * @param int|null $partnerType Optional partner type filter
     *
     * @return array<int,array{partner_id:int,partner_type:int,partner_detail_id:int,text:string}>
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function findPartnerTransactions(int $partnerId, ?int $partnerType = null): array;

    /**
     * Find accounts associated with settled partner transactions.
     *
     * Each row is a distinct partner/account pair. Accounts are the bank
     * account value stored on the transaction, which is also one of the
     * fields used to build the keyword search text.
     *
     * @return array<int,array{partner_id:int,partner_type:int,partner_detail_id:int,account:string}>
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function findPartnerAccountAssociations(): array;

    /**
     * Count distinct partner patterns that have used an account.
     *
     * The returned count is the cluster size used by the scoring engine.
     * A partner pattern is identified by partner ID, type, and detail ID.
     *
     * @param string $accountNumber Transaction account number
     *
     * @return int Number of distinct partner patterns for the account
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function countDistinctPartnersForAccount(string $accountNumber): int;
}
