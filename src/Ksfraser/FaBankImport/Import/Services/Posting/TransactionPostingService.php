<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Services\Posting;

use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use ksfraser\CommonDb\Contract\DbConnectionInterface;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\Interfaces\ITransactionRepository;
use Ksfraser\FaBankImport\Import\Exceptions\PostingException;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\ITransactionPostingService;

/**
 * Copies an approved duplicate transaction into the main bi_transactions table.
 *
 * The service is idempotent on transaction_code: if a main transaction already
 * exists for the code it returns that row's id instead of inserting a second
 * copy. Successful inserts also record a POSTED audit entry against the
 * duplicate so the review history retains the posting outcome. When a shared
 * DB connection is supplied, the insert and audit run in one transaction. If
 * no connection is supplied, an audit failure removes the newly inserted main
 * transaction so a retry can repair the link without leaving an orphan behind.
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class TransactionPostingService implements ITransactionPostingService
{
    public const SOURCE_DUPLICATE_REVIEW = 'duplicate_review';
    public const AUDIT_STATUS_POSTED = 'POSTED';
    public const DEFAULT_ACTOR = 'system';

    /** @var IDuplicateTransactionRepository */
    private $duplicateRepository;

    /** @var ITransactionRepository */
    private $transactionRepository;

    /** @var LoggerInterface */
    private $logger;

    /** @var DbConnectionInterface|null */
    private $db;

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function __construct(
        IDuplicateTransactionRepository $duplicateRepository,
        ITransactionRepository $transactionRepository,
        LoggerInterface $logger,
        ?DbConnectionInterface $db = null
    ) {
        $this->duplicateRepository = $duplicateRepository;
        $this->transactionRepository = $transactionRepository;
        $this->logger = $logger;
        $this->db = $db;
    }

    /**
     * @param int $duplicateId The duplicate transaction ID
     * @param string $transactionCode The transaction code to copy
     * @param float $amount The transaction amount
     * @param string $decisionStatus The APPROVED decision status
     * @return int The main transaction ID
     * @throws PostingException When validation, lookup, insert, or audit fails
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function copyApprovedTransaction(
        int $duplicateId,
        string $transactionCode,
        float $amount,
        string $decisionStatus
    ): int {
        $transactionCode = trim($transactionCode);
        $normalizedStatus = strtoupper(trim($decisionStatus));

        if ($duplicateId <= 0) {
            throw new PostingException('Duplicate ID must be greater than zero');
        }

        if ($transactionCode === '') {
            throw new PostingException('Transaction code cannot be empty');
        }

        if ($amount <= 0) {
            throw new PostingException('Transaction amount must be greater than zero');
        }

        if ($normalizedStatus !== DuplicateTransaction::STATUS_APPROVED) {
            throw new PostingException(
                "Only APPROVED duplicates can be posted; got {$normalizedStatus}"
            );
        }

        try {
            $duplicate = $this->duplicateRepository->findById($duplicateId);

            if (strtoupper($duplicate->getDecisionStatus()) !== DuplicateTransaction::STATUS_APPROVED) {
                throw new PostingException(
                    "Duplicate {$duplicateId} is not APPROVED and cannot be posted"
                );
            }

            $existing = $this->transactionRepository->findByCode($transactionCode);

            if ($existing !== null) {
                $existingId = $this->extractTransactionId($existing, $transactionCode);

                $this->ensurePostingAuditLink($duplicate, $existingId);

                $this->logger->info(
                    'Transaction already posted; returning existing main transaction',
                    [
                        'duplicate_id' => $duplicateId,
                        'transaction_code' => $transactionCode,
                        'main_txn_id' => $existingId,
                    ]
                );

                return $existingId;
            }

            $mainTransactionId = $this->persistPostedTransaction(
                $duplicate,
                $transactionCode,
                $amount,
                $normalizedStatus
            );
        } catch (PostingException $e) {
            throw $e;
        } catch (\Throwable $e) {
            $this->logger->error(
                'Failed to post approved duplicate transaction',
                [
                    'duplicate_id' => $duplicateId,
                    'transaction_code' => $transactionCode,
                    'error' => $e->getMessage(),
                ]
            );

            throw new PostingException(
                "Failed to post duplicate {$duplicateId}: {$e->getMessage()}",
                0,
                $e
            );
        }

        $this->logger->info(
            'Approved duplicate transaction posted to main ledger',
            [
                'duplicate_id' => $duplicateId,
                'transaction_code' => $transactionCode,
                'main_txn_id' => $mainTransactionId,
                'amount' => $amount,
            ]
        );

        return $mainTransactionId;
    }

    /**
     * Insert the main transaction and its posting audit link atomically when possible.
     *
     * @param DuplicateTransaction $duplicate
     * @param string $transactionCode
     * @param float $amount
     * @param string $decisionStatus
     * @return int
     * @throws \Throwable
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function persistPostedTransaction(
        DuplicateTransaction $duplicate,
        string $transactionCode,
        float $amount,
        string $decisionStatus
    ): int {
        $mainTransactionId = 0;
        $inTransaction = false;

        try {
            if ($this->db !== null) {
                $this->db->beginTransaction();
                $inTransaction = true;
            }

            $mainTransactionId = $this->transactionRepository->create(
                $this->buildTransactionData($duplicate, $transactionCode, $amount, $decisionStatus)
            );

            if ($mainTransactionId <= 0) {
                throw new PostingException(
                    "Transaction repository returned an invalid id for {$transactionCode}"
                );
            }

            $this->recordPostingAudit($duplicate, $mainTransactionId);

            if ($inTransaction) {
                $this->db->commit();
                $inTransaction = false;
            }

            return $mainTransactionId;
        } catch (\Throwable $error) {
            if ($inTransaction) {
                try {
                    $this->db->rollBack();
                    $this->logger->warning(
                        'Rolled back posting transaction after failure',
                        [
                            'main_txn_id' => $mainTransactionId,
                            'error' => $error->getMessage(),
                        ]
                    );
                } catch (\Throwable $rollbackError) {
                    $this->logger->error(
                        'Failed to roll back posting transaction',
                        [
                            'main_txn_id' => $mainTransactionId,
                            'error' => $error->getMessage(),
                            'rollback_error' => $rollbackError->getMessage(),
                        ]
                    );
                }
            } elseif ($mainTransactionId > 0) {
                $this->rollbackMainTransaction($mainTransactionId, $error);
            }

            throw $error;
        }
    }

    /**
     * Ensure an existing main transaction has a POSTED audit link for this duplicate.
     *
     * @param DuplicateTransaction $duplicate
     * @param int $mainTransactionId
     * @return void
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function ensurePostingAuditLink(
        DuplicateTransaction $duplicate,
        int $mainTransactionId
    ): void {
        $duplicateId = $duplicate->getDuplicateId();

        foreach ($this->duplicateRepository->getAuditHistory($duplicateId) as $entry) {
            $status = strtoupper((string) ($entry['posted_status'] ?? $entry['posting_status'] ?? ''));
            $linkedId = $entry['main_transaction_id'] ?? null;

            if ($status === self::AUDIT_STATUS_POSTED
                && $linkedId !== null
                && (int) $linkedId === $mainTransactionId
            ) {
                return;
            }
        }

        $this->recordPostingAudit($duplicate, $mainTransactionId);

        $this->logger->info(
            'Repaired missing posting audit link',
            [
                'duplicate_id' => $duplicateId,
                'main_txn_id' => $mainTransactionId,
            ]
        );
    }

    /**
     * @param DuplicateTransaction $duplicate
     * @param int $mainTransactionId
     * @return void
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function recordPostingAudit(
        DuplicateTransaction $duplicate,
        int $mainTransactionId
    ): void {
        $decidedBy = $duplicate->getDecidedBy();

        if ($decidedBy === null || $decidedBy === '') {
            $decidedBy = self::DEFAULT_ACTOR;
        }

        $this->duplicateRepository->auditDecision(
            $duplicate->getDuplicateId(),
            self::AUDIT_STATUS_POSTED,
            $decidedBy,
            new DateTimeImmutable('now'),
            'Posted to main transactions table',
            null,
            $mainTransactionId
        );
    }

    /**
     * Remove a newly inserted main transaction when its audit link cannot be written.
     *
     * @param int $mainTransactionId
     * @param \Throwable $auditError
     * @return void
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function rollbackMainTransaction(int $mainTransactionId, \Throwable $auditError): void
    {
        try {
            if ($this->transactionRepository->delete($mainTransactionId)) {
                $this->logger->warning(
                    'Removed main transaction after audit link failure',
                    [
                        'main_txn_id' => $mainTransactionId,
                        'error' => $auditError->getMessage(),
                    ]
                );
                return;
            }
        } catch (\Throwable $rollbackError) {
            $this->logger->error(
                'Failed to roll back main transaction after audit link failure',
                [
                    'main_txn_id' => $mainTransactionId,
                    'audit_error' => $auditError->getMessage(),
                    'rollback_error' => $rollbackError->getMessage(),
                ]
            );
            return;
        }

        $this->logger->error(
            'Main transaction rollback reported no deletion after audit link failure',
            [
                'main_txn_id' => $mainTransactionId,
                'audit_error' => $auditError->getMessage(),
            ]
        );
    }

    /**
     * @param DuplicateTransaction $duplicate
     * @param string $transactionCode
     * @param float $amount
     * @param string $decisionStatus
     * @return array<string,mixed>
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function buildTransactionData(
        DuplicateTransaction $duplicate,
        string $transactionCode,
        float $amount,
        string $decisionStatus
    ): array {
        $transactionDate = $duplicate->getTransDate()->format('Y-m-d');
        $description = $duplicate->getDescription();

        if ($description === null || $description === '') {
            $description = $duplicate->getCounterpartyName();
        }

        return [
            'smt_id' => 0,
            'valueTimestamp' => $transactionDate,
            'entryTimestamp' => $transactionDate,
            'account' => (string) $duplicate->getBankAccountId(),
            'accountName' => $duplicate->getCounterpartyName(),
            'transactionType' => '',
            'transactionCode' => $transactionCode,
            'transactionCodeDesc' => '',
            'transactionDC' => $amount < 0 ? 'D' : 'C',
            'transactionAmount' => $amount,
            'transactionTitle' => $description,
            'status' => 0,
            'matchinfo' => self::SOURCE_DUPLICATE_REVIEW . ':' . $duplicate->getDuplicateId(),
            'fitid' => $duplicate->getMatchedToCode(),
            'merchant' => $duplicate->getCounterpartyName(),
            'category' => $duplicate->getPartnerType(),
            'memo' => $duplicate->getDescription(),
            'source' => self::SOURCE_DUPLICATE_REVIEW,
            'duplicate_id' => $duplicate->getDuplicateId(),
            'decision_status' => $decisionStatus,
        ];
    }

    /**
     * @param object $existing
     * @param string $transactionCode
     * @return int
     * @throws PostingException
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function extractTransactionId($existing, string $transactionCode): int
    {
        if (method_exists($existing, 'getId')) {
            $id = (int) $existing->getId();

            if ($id > 0) {
                return $id;
            }
        }

        if (isset($existing->id)) {
            $id = (int) $existing->id;

            if ($id > 0) {
                return $id;
            }
        }

        throw new PostingException(
            "Existing transaction for {$transactionCode} has no usable id"
        );
    }
}
