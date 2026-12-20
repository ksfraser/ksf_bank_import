<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Services\Posting;

use DateTimeImmutable;
use ksfraser\CommonDb\Contract\DbConnectionInterface;
use Ksfraser\FaBankImport\Import\Exceptions\PostingException;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcJournalPostingRequestDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcJournalPostingResultDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcSplitRow;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IGcJournalPostingService;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\Interfaces\IGcSplitRepository;
use Psr\Log\LoggerInterface;

/**
 * Posts approved GnuCash import transactions as journal entries (1 JE per GC
 * transaction), routing each split to its mapped FA GL account.
 *
 * Workflow:
 *   1. Validate request (APPROVED status, non-empty transaction code)
 *   2. Load GC splits for the transaction code from bi_gc_splits
 *   3. Verify every split has an FA GL account mapping resolved
 *   4. Apply GST rolling when the GST flag is not set (GST amounts merge into
 *      the expense item line instead of posting separately)
 *   5. Build JE line data (account, amount, DC, memo per line)
 *   6. Post a tracking row to bi_transactions (source = 'gc_journal')
 *   7. Return SUCCESS with JE lines, or UNMAPPED/ERROR on failure
 *
 * Splits without an FA GL account mapping are reported as unmapped and block
 * posting until a mapping is provided via the UI (D3).
 *
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
final class GcJournalPostingService implements IGcJournalPostingService
{
    public const SOURCE_GC_JOURNAL = 'gc_journal';

    /** @var IGcSplitRepository */
    private $splitRepository;

    /** @var IDuplicateTransactionRepository */
    private $duplicateRepository;

    /** @var DbConnectionInterface */
    private $db;

    /** @var LoggerInterface */
    private $logger;

    /** @var callable|null */
    private $sleeper;

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function __construct(
        IGcSplitRepository $splitRepository,
        IDuplicateTransactionRepository $duplicateRepository,
        DbConnectionInterface $db,
        LoggerInterface $logger,
        ?callable $sleeper = null
    ) {
        $this->splitRepository = $splitRepository;
        $this->duplicateRepository = $duplicateRepository;
        $this->db = $db;
        $this->logger = $logger;
        $this->sleeper = $sleeper;
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function postGcJournal(GcJournalPostingRequestDTO $request): GcJournalPostingResultDTO
    {
        try {
            $this->logger->info(
                "Starting GC journal posting for duplicate {$request->duplicateId}",
                ['transaction_code' => $request->transactionCode]
            );

            // Step 1: Validate request
            $this->validateRequest($request);

            // Step 2: Load splits for this transaction code
            $splits = $this->splitRepository->findSplitsByTransactionCode(
                $request->transactionCode
            );

            if (empty($splits)) {
                return GcJournalPostingResultDTO::error(
                    $request->duplicateId,
                    $request->transactionCode,
                    "No GC splits found for transaction {$request->transactionCode}"
                );
            }

            // Step 3: Verify all splits have FA GL account mapping
            $unmapped = array_filter(
                $splits,
                fn(GcSplitRow $s): bool => !$s->isMapped()
            );

            if (count($unmapped) > 0) {
                $unmappedIds = array_map(
                    fn(GcSplitRow $s): int => $s->gcSplitId,
                    array_values($unmapped)
                );

                $this->logger->warning(
                    "GC journal posting blocked: unmapped splits",
                    [
                        'duplicate_id' => $request->duplicateId,
                        'unmapped_split_ids' => $unmappedIds,
                    ]
                );

                return GcJournalPostingResultDTO::unmapped(
                    $request->duplicateId,
                    $request->transactionCode,
                    $unmappedIds
                );
            }

            // Step 4: Apply GST rolling when GST flag is not set
            $jeLines = $this->buildJeLines($splits, $request->gstFlag);

            // Step 5: Post tracking row to bi_transactions
            $mainTransactionId = $this->postTrackingRow($request, $jeLines);

            // Step 6: Record posting audit
            $this->recordPostingAudit($request, $mainTransactionId);

            $this->logger->info(
                "GC journal posted successfully",
                [
                    'duplicate_id' => $request->duplicateId,
                    'transaction_code' => $request->transactionCode,
                    'je_line_count' => count($jeLines),
                    'main_txn_id' => $mainTransactionId,
                ]
            );

            return GcJournalPostingResultDTO::success(
                $request->duplicateId,
                $request->transactionCode,
                $jeLines,
                $mainTransactionId
            );
        } catch (PostingException $e) {
            $this->logger->error(
                "GC journal posting failed for duplicate {$request->duplicateId}",
                ['error' => $e->getMessage()]
            );
            return GcJournalPostingResultDTO::error(
                $request->duplicateId,
                $request->transactionCode,
                $e->getMessage()
            );
        } catch (\Throwable $e) {
            $this->logger->error(
                "GC journal posting failed for duplicate {$request->duplicateId}",
                ['error' => $e->getMessage(), 'exception' => $e]
            );
            return GcJournalPostingResultDTO::error(
                $request->duplicateId,
                $request->transactionCode,
                $e->getMessage()
            );
        }
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function postBatch(array $requests): array
    {
        $results = [];

        foreach ($requests as $request) {
            $results[] = $this->postGcJournal($request);
        }

        return $results;
    }

    /**
     * Validate the posting request.
     *
     * @param GcJournalPostingRequestDTO $request
     * @throws PostingException
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function validateRequest(GcJournalPostingRequestDTO $request): void
    {
        if ($request->duplicateId <= 0) {
            throw new PostingException('Duplicate ID must be greater than zero');
        }

        if ($request->transactionCode === '') {
            throw new PostingException('Transaction code cannot be empty');
        }

        if (strtoupper($request->decisionStatus) !== 'APPROVED') {
            throw new PostingException(
                "Only APPROVED duplicates can be posted; got {$request->decisionStatus}"
            );
        }
    }

    /**
     * Build JE line data from GC splits.
     *
     * When the GST flag is not set, GST split amounts are merged into the first
     * expense (non-bank, non-GST) line instead of posting separately.
     *
     * @param GcSplitRow[] $splits
     * @param bool $gstFlag Whether GST should post to a separate GL line
     * @return array<int,array<string,mixed>> JE lines: account, amount, dc, memo, gc_split_id
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function buildJeLines(array $splits, bool $gstFlag): array
    {
        // Identify GST splits (account name or memo contains GST/tax)
        $gstSplits = [];
        $nonGstSplits = [];
        $bankSplit = null;

        foreach ($splits as $split) {
            $isGst = $this->isGstSplit($split);

            if ($split->isBankSplit === 1) {
                $bankSplit = $split;
            } elseif ($isGst) {
                $gstSplits[] = $split;
            } else {
                $nonGstSplits[] = $split;
            }
        }

        $jeLines = [];

        // Always post the bank split (money in/out for the imported account)
        if ($bankSplit !== null) {
            $jeLines[] = $this->jeLineFromSplit($bankSplit);
        }

        $gstTotal = 0.0;
        foreach ($gstSplits as $split) {
            $gstTotal += $split->splitAmount;
        }

        if (!$gstFlag && $gstTotal > 0.0 && count($nonGstSplits) > 0) {
            // Roll GST into the first non-GST expense line
            $firstExpense = $nonGstSplits[0];
            $firstExpenseWithGst = new GcSplitRow(
                $firstExpense->gcSplitId,
                $firstExpense->transactionCode,
                $firstExpense->lineNo,
                $firstExpense->totalLines,
                $firstExpense->gcAccountCode,
                $firstExpense->gcAccountName,
                $firstExpense->splitAmount + $gstTotal,
                $firstExpense->splitDc,
                $firstExpense->splitMemo,
                $firstExpense->isBankSplit,
                $firstExpense->faGlAccount
            );
            $jeLines[] = $this->jeLineFromSplit($firstExpenseWithGst);

            // Post remaining non-GST splits (excluding the first which now has GST)
            for ($i = 1; $i < count($nonGstSplits); $i++) {
                $jeLines[] = $this->jeLineFromSplit($nonGstSplits[$i]);
            }
        } else {
            // Post all non-GST splits separately
            foreach ($nonGstSplits as $split) {
                $jeLines[] = $this->jeLineFromSplit($split);
            }

            // When GST flag is set, post GST splits separately
            if ($gstFlag) {
                foreach ($gstSplits as $split) {
                    $jeLines[] = $this->jeLineFromSplit($split);
                }
            }
        }

        return $jeLines;
    }

    /**
     * Determine whether a split represents GST (goods and services tax).
     *
     * Heuristic: account name or split memo contains "GST" or "tax".
     *
     * @param GcSplitRow $split
     * @return bool
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function isGstSplit(GcSplitRow $split): bool
    {
        $name = strtolower($split->gcAccountName ?? '');
        $memo = strtolower($split->splitMemo ?? '');

        return strpos($name, 'gst') !== false
            || strpos($name, 'tax') !== false
            || strpos($memo, 'gst') !== false
            || strpos($memo, 'tax') !== false;
    }

    /**
     * Build a single JE line array from a GC split row.
     *
     * @param GcSplitRow $split
     * @return array<string,mixed> account, amount, dc, memo, gc_split_id
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function jeLineFromSplit(GcSplitRow $split): array
    {
        return [
            'account' => $split->faGlAccount,
            'amount' => $split->splitAmount,
            'dc' => $split->splitDc,
            'memo' => $split->splitMemo ?? '',
            'gc_split_id' => $split->gcSplitId,
            'gc_account_code' => $split->gcAccountCode,
            'gc_account_name' => $split->gcAccountName,
        ];
    }

    /**
     * Post a tracking row to bi_transactions for the GC journal.
     *
     * @param GcJournalPostingRequestDTO $request
     * @param array<int,array<string,mixed>> $jeLines
     * @return int The main transaction ID
     * @throws PostingException
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function postTrackingRow(
        GcJournalPostingRequestDTO $request,
        array $jeLines
    ): int {
        $transactionDate = $request->decidedAt->format('Y-m-d');
        $totalAmount = 0.0;

        foreach ($jeLines as $line) {
            $totalAmount += (float) $line['amount'];
        }

        $data = [
            'smt_id' => 0,
            'valueTimestamp' => $transactionDate,
            'entryTimestamp' => $transactionDate,
            'account' => $request->duplicateId,
            'accountName' => 'GC Journal: ' . $request->transactionCode,
            'transactionType' => 'GC_JE',
            'transactionCode' => $request->transactionCode,
            'transactionCodeDesc' => $request->decisionReason,
            'transactionDC' => 'C',
            'transactionAmount' => $totalAmount,
            'transactionTitle' => 'GC Journal Entry',
            'status' => 0,
            'matchinfo' => self::SOURCE_GC_JOURNAL . ':' . $request->duplicateId,
            'fitid' => $request->transactionCode,
            'merchant' => 'GnuCash Import',
            'category' => 'GC_JE',
            'memo' => 'GC journal entry with ' . count($jeLines) . ' lines',
            'source' => self::SOURCE_GC_JOURNAL,
            'duplicate_id' => $request->duplicateId,
            'decision_status' => 'APPROVED',
        ];

        $columns = array_keys($data);
        $params = array_values($data);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));

        $this->db->executeUpdate(
            'INSERT INTO 0_bi_transactions (' . implode(', ', $columns) . ')'
            . ' VALUES (' . $placeholders . ')',
            $params
        );

        return (int) $this->db->lastInsertId();
    }

    /**
     * Record a POSTED audit entry for the duplicate.
     *
     * @param GcJournalPostingRequestDTO $request
     * @param int $mainTransactionId
     * @return void
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function recordPostingAudit(
        GcJournalPostingRequestDTO $request,
        int $mainTransactionId
    ): void {
        $decidedBy = $request->decidedBy;
        if ($decidedBy === null || $decidedBy === '') {
            $decidedBy = 'system';
        }

        $this->duplicateRepository->auditDecision(
            $request->duplicateId,
            'POSTED',
            $decidedBy,
            new DateTimeImmutable('now'),
            'Posted as GC journal entry',
            null,
            $mainTransactionId
        );
    }
}
