<?php

declare(strict_types=1);

/** @BABOK RTM: FR-007 / BR-004 / ARCH-010*/
namespace Ksfraser\FaBankImport\StatementReconcile\Application;

use Ksfraser\FaBankImport\StatementReconcile\Domain\Exception\ReconciliationException;
use Ksfraser\FaBankImport\StatementReconcile\Domain\Repository\ReconciliationSessionRepositoryInterface;
use Ksfraser\FaBankImport\StatementReconcile\Domain\Service\ReconciliationCommitServiceInterface;

/**
 * Commits an approved ReconciliationSession to FA by replicating FA's native
 * bank reconciliation persistence — without touching any FA core file.
 *
 * What it does on commit:
 *  1. Loads and approves the ReconciliationSession.
 *  2. For each matched pair that carries FA composite key fields:
 *       UPDATE 0_bank_trans SET reconciled = '<statementEndDate>'
 *        WHERE type = <faTransType> AND trans_no = <faTransNo>
 *  3. Updates the bank account record:
 *       UPDATE 0_bank_accounts
 *          SET last_reconciled_date   = '<statementEndDate>',
 *              ending_reconcile_balance = <closingBalance>
 *        WHERE id = <bankAccountId>
 *  4. Persists the updated ReconciliationSession (status → 'approved') in our
 *     supplementary `bi_reconciliation_session` table.
 *
 * FA globals `db_query()`, `db_escape()`, and `TB_PREF` must be available
 * (i.e. FA's bootstrap has been executed before calling commit()).
 *
 * @package Ksfraser\FaBankImport\StatementReconcile\Application
 * @author  Kevin Fraser
 */
/**
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001

 */
class ReconciliationCommitService implements ReconciliationCommitServiceInterface
{
    /** @var ReconciliationSessionRepositoryInterface */
    private $sessionRepo;

    /**
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
     * @param ReconciliationSessionRepositoryInterface $sessionRepo
     */
    public function __construct(ReconciliationSessionRepositoryInterface $sessionRepo)
    {
        $this->sessionRepo = $sessionRepo;
    }

    /**
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
     * {@inheritdoc}
     *
     * @throws ReconciliationException If the session is not found or already approved.
     * @throws \RuntimeException       If the FA database helpers are unavailable.
     */
    public function commit(
        int $sessionId,
        int $userId,
        int $bankAccountId,
        string $statementEndDate,
        float $closingBalance
    ): void {
        if (!$this->isFaDbAvailable()) {
            throw new \RuntimeException(
                'ReconciliationCommitService requires FA db_query() — '
                . 'ensure FA session bootstrap has run before calling commit().'
            );
        }

        // 1. Load and approve the session aggregate.
        $session = $this->sessionRepo->findById($sessionId);
        if ($session === null) {
            throw ReconciliationException::sessionNotFound($sessionId);
        }

        $session->approve($userId);

        // 2. Mark each matched FA bank transaction as reconciled.
        //    Pairs with null FA keys are skipped (legacy unit-test fixtures only).
        foreach ($session->getMatchedPairs() as $pair) {
            $faType = $pair->getFaTransType();
            $faNo   = $pair->getFaTransNo();

            if ($faType === null || $faNo === null) {
                error_log(
                    'ReconciliationCommitService: pair for statementLine='
                    . $pair->getStatementLineId()
                    . ' has no FA keys — skipping 0_bank_trans update.'
                );
                continue;
            }

            $this->markFaBankTransactionReconciled($faType, $faNo, $statementEndDate);
        }

        // 3. Update bank account's last reconciled date and balance.
        $this->updateBankAccount($bankAccountId, $statementEndDate, $closingBalance);

        // 4. Persist the approved session in our metadata table.
        $this->sessionRepo->save($session);
    }

    // -------------------------------------------------------------------------
    // Protected helpers (overridable in tests)
    // -------------------------------------------------------------------------

    /**
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
     * Whether the FA db_query global is available.
     * Overridable in tests.
     *
     * @return bool
     */
    protected function isFaDbAvailable(): bool
    {
        return function_exists('db_query');
    }

    /**
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
     * Replicate FA's reconciliation commit for a single 0_bank_trans row.
     *
     * Sets `reconciled` to the statement end date (FA's convention for marking
     * a transaction as reconciled).  Rows already reconciled are left unchanged
     * (the AND clause guards against double-reconciliation).
     *
     * @param int    $faTransType
     * @param int    $faTransNo
     * @param string $reconciledDate  YYYY-MM-DD
     */
    protected function markFaBankTransactionReconciled(
        int $faTransType,
        int $faTransNo,
        string $reconciledDate
    ): void {
        $sql = 'UPDATE ' . TB_PREF . "bank_trans
                   SET reconciled = " . db_escape($reconciledDate) . "
                 WHERE type     = " . db_escape((string) $faTransType) . "
                   AND trans_no = " . db_escape((string) $faTransNo) . "
                   AND (reconciled = '0000-00-00' OR reconciled IS NULL)";

        db_query($sql, 'ReconciliationCommitService: could not update 0_bank_trans.reconciled');
    }

    /**
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
     * Replicate FA's bank account update after reconciliation.
     *
     * @param int    $bankAccountId
     * @param string $statementEndDate  YYYY-MM-DD
     * @param float  $closingBalance
     */
    protected function updateBankAccount(
        int $bankAccountId,
        string $statementEndDate,
        float $closingBalance
    ): void {
        $sql = 'UPDATE ' . TB_PREF . 'bank_accounts
                   SET last_reconciled_date    = ' . db_escape($statementEndDate) . ',
                       ending_reconcile_balance = ' . db_escape((string)$closingBalance) . '
                 WHERE id = ' . db_escape((string)$bankAccountId);

        db_query($sql, 'ReconciliationCommitService: could not update 0_bank_accounts');
    }
}
