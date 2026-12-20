<?php
namespace Ksfraser\FaBankImport\Import\Services\Posting;

use Psr\Log\LoggerInterface;
use DateTimeImmutable;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\Interfaces\ITransactionRepository;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\PostingRequestDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\PostingResultDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IPostingOrchestratorService;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IPostingEligibilityService;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\ITransactionPostingService;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IArchiveService;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IRetryPolicy;
use Ksfraser\FaBankImport\Import\Exceptions\PostingException;

/**
 * Main orchestration service for posting (copying) approved duplicates to main transaction table.
 * 
 * Workflow:
 * 1. Check posting eligibility based on review decision and amount
 * 2. Route based on eligibility:
 *    - ELIGIBLE → copy to bi_transactions (with audit trail)
 *    - SKIP → archive the rejection
 *    - HOLD → mark for manual review
 *    - ERROR → log and return error
 * 3. Handle errors with retry logic (exponential backoff)
 * 4. Log audit trail for all outcomes
 * 
 * Dependencies injected: IDuplicateTransactionRepository, ITransactionRepository,
 * IPostingEligibilityService, ITransactionPostingService, IArchiveService, IRetryPolicy
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class PostingOrchestratorService implements IPostingOrchestratorService
{
    /** @var IDuplicateTransactionRepository */
    private $duplicateRepo;
    /** @var ITransactionRepository */
    private $mainRepo;
    /** @var IPostingEligibilityService */
    private $eligibility;
    /** @var ITransactionPostingService */
    private $postingService;
    /** @var IArchiveService */
    private $archiveService;
    /** @var IRetryPolicy */
    private $retryPolicy;
    /** @var LoggerInterface */
    private $logger;
    /** @var callable|null */
    private $sleeper;

    /**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function __construct(
        IDuplicateTransactionRepository $duplicateRepo,
        ITransactionRepository $mainRepo,
        IPostingEligibilityService $eligibility,
        ITransactionPostingService $postingService,
        IArchiveService $archiveService,
        IRetryPolicy $retryPolicy,
        LoggerInterface $logger,
        ?callable $sleeper = null
    ) {
        $this->duplicateRepo = $duplicateRepo;
        $this->mainRepo = $mainRepo;
        $this->eligibility = $eligibility;
        $this->postingService = $postingService;
        $this->archiveService = $archiveService;
        $this->retryPolicy = $retryPolicy;
        $this->logger = $logger;
        $this->sleeper = $sleeper;
    }

    /**
     * Execute posting for a single duplicate transaction.
     * Routes based on eligibility: copy → archive → hold → error.
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function executePosting(PostingRequestDTO $request): PostingResultDTO
    {
        try {
            $this->logger->info(
                "Starting posting for duplicate {$request->duplicateId}",
                ['transaction_code' => $request->transactionCode]
            );

            // Step 1: Check eligibility
            $eligibility = $this->eligibility->determineEligibility(
                $request->decisionStatus,
                $request->amount
            );

            // Step 2: Route based on eligibility
            switch ($eligibility) {
                case 'ELIGIBLE':
                    return $this->copyToMainTable($request);
                case 'SKIP':
                    return $this->handleSkipped($request);
                case 'HOLD':
                    return $this->handleHeld($request);
                case 'ERROR':
                    return $this->handleError($request, 'Invalid eligibility state');
                default:
                    return $this->handleError($request, "Unexpected eligibility status: {$eligibility}");
            }
        } catch (\Throwable $e) {
            $this->logger->error(
                "Posting failed for duplicate {$request->duplicateId}",
                ['error' => $e->getMessage(), 'exception' => $e]
            );
            return PostingResultDTO::error($request->duplicateId, $e->getMessage());
        }
    }

    /**
     * Happy path: Copy approved transaction to main table.
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function copyToMainTable(PostingRequestDTO $request): PostingResultDTO
    {
        $retryAttempt = 1;

        while (true) {
            try {
                $mainTxnId = $this->postingService->copyApprovedTransaction(
                    $request->duplicateId,
                    $request->transactionCode,
                    $request->amount,
                    $request->decisionStatus
                );

                $this->logger->info(
                    "Transaction copied to main ledger",
                    [
                        'main_txn_id' => $mainTxnId,
                        'duplicate_id' => $request->duplicateId,
                        'amount' => $request->amount
                    ]
                );

                return PostingResultDTO::posted($request->duplicateId, $mainTxnId);
            } catch (\Exception $e) {
                $delay = $this->retryPolicy->calculateBackoff($retryAttempt);

                if ($delay < 0) {
                    $this->logger->error(
                        "Failed to copy transaction to main table",
                        [
                            'error' => $e->getMessage(),
                            'duplicate_id' => $request->duplicateId,
                            'retry_attempts' => $retryAttempt - 1,
                        ]
                    );
                    throw $e;
                }

                $this->logger->warning(
                    "Posting failed; retrying with exponential backoff",
                    [
                        'error' => $e->getMessage(),
                        'duplicate_id' => $request->duplicateId,
                        'retry_attempt' => $retryAttempt,
                        'delay_seconds' => $delay,
                    ]
                );

                $this->sleepBeforeRetry($delay);
                $retryAttempt++;
            }
        }
    }

    /**
     * Sleep between retry attempts.
     *
     * @param int $seconds
     * @return void
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function sleepBeforeRetry(int $seconds): void
    {
        if ($this->sleeper !== null) {
            call_user_func($this->sleeper, $seconds);
            return;
        }

        sleep($seconds);
    }

    /**
     * Skip path: Archive rejected or investigate transactions.
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function handleSkipped(PostingRequestDTO $request): PostingResultDTO
    {
        try {
            $this->archiveService->archive(
                $request->duplicateId,
                $request->decisionStatus,
                $request->decisionReason
            );

            $this->logger->info(
                "Transaction skipped - archived as {$request->decisionStatus}",
                ['duplicate_id' => $request->duplicateId]
            );

            return PostingResultDTO::skipped($request->duplicateId, $request->decisionStatus);
        } catch (\Exception $e) {
            $this->logger->error(
                "Failed to archive transaction",
                ['error' => $e->getMessage()]
            );
            return PostingResultDTO::error($request->duplicateId, "Archival failed: {$e->getMessage()}");
        }
    }

    /**
     * Hold path: Transaction held for manual review.
     * Common reasons: PENDING status, amount exceeds limit, business rule constraint.
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function handleHeld(PostingRequestDTO $request): PostingResultDTO
    {
        $reason = $request->decisionStatus === 'PENDING'
            ? 'Awaiting review completion'
            : 'Amount or business rule constraint';

        $this->logger->warning(
            "Transaction held for manual review",
            ['duplicate_id' => $request->duplicateId, 'reason' => $reason]
        );

        return PostingResultDTO::held($request->duplicateId, $reason);
    }

    /**
     * Error path: Invalid state or eligibility result.
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function handleError(PostingRequestDTO $request, string $message): PostingResultDTO
    {
        $this->logger->error(
            "Posting error for duplicate",
            ['duplicate_id' => $request->duplicateId, 'message' => $message]
        );

        return PostingResultDTO::error($request->duplicateId, $message);
    }

    /**
     * Execute batch posting for all approved transactions up to limit.
     * @return array<PostingResultDTO>
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function executeBatch(int $limit = 1000): array
    {
        $results = [];
        $transactions = $this->duplicateRepo->findApprovedForPosting($limit);

        $this->logger->info("Starting batch posting", ['count' => count($transactions)]);

        foreach ($transactions as $txn) {
            $request = $this->buildRequest($txn);
            $result = $this->executePosting($request);
            $results[] = $result;
        }

        $this->logger->info("Batch posting complete", [
            'total' => count($results),
            'posted' => count(array_filter($results, function ($r) { return $r->isSuccessful(); })),
            'errors' => count(array_filter($results, function ($r) { return $r->isFailed(); })),
        ]);

        return $results;
    }

    /**
     * Query posting status for a transaction.
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function getPostingStatus(int $duplicateId): PostingResultDTO
    {
        $audit = $this->duplicateRepo->getAuditHistory($duplicateId);

        if (empty($audit)) {
            throw new PostingException("No posting record found for duplicate {$duplicateId}");
        }

        // Most recent audit entry (first in descending order)
        return PostingResultDTO::fromArray($audit[0]);
    }

    /**
     * Build PostingRequestDTO from DuplicateTransaction entity.
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function buildRequest(DuplicateTransaction $txn): PostingRequestDTO
    {
        return new PostingRequestDTO(
            duplicateId: $txn->getDuplicateId(),
            transactionCode: $txn->getTransactionCode(),
            amount: $txn->getAmount(),
            decisionStatus: $txn->getDecisionStatus(),
            decidedBy: (string) $txn->getDecidedBy(),
            decidedAt: DateTimeImmutable::createFromMutable($txn->getDecidedAt() ?? new \DateTime()),
            decisionReason: $txn->getReason() ?? ''
        );
    }
}
