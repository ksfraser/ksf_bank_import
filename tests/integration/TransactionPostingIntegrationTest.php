<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Integration;

use DateTimeImmutable;
use ksfraser\CommonDb\Adapter\PdoDbAdapter;
use Ksfraser\FaBankImport\Import\Events\DomainEvent;
use Ksfraser\FaBankImport\Import\Services\Archive\ArchiveService;
use Ksfraser\FaBankImport\Import\Services\Posting\ArchiveServiceAdapter;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\PostingRequestDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\PostingEligibilityService;
use Ksfraser\FaBankImport\Import\Services\Posting\PostingOrchestratorService;
use Ksfraser\FaBankImport\Import\Services\Posting\RetryPolicyService;
use Ksfraser\FaBankImport\Import\Services\Posting\TransactionPostingService;
use Ksfraser\FaBankImport\Import\Services\Review\AdminReviewService;
use Ksfraser\FaBankImport\Import\Services\Review\DTOs\ReviewDecisionRequest;
use Ksfraser\FaBankImport\Import\Services\Review\DuplicateReviewService;
use Ksfraser\FaBankImport\Import\Services\Review\Interfaces\IEventPublisher;
use Ksfraser\FaBankImport\Import\Services\Review\Interfaces\ILogger;
use Ksfraser\FaBankImport\Repositories\ArchiveRepository;
use Ksfraser\FaBankImport\Repositories\DuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\PostingTransactionRepository;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * End-to-end posting integration tests.
 *
 * Wires the real review, archive, posting, and repository implementations over
 * an in-memory SQLite schema shaped like the production tables. The tests cover
 * review -> archive -> post, idempotent re-posting, held pending rows, and
 * failure reporting.
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class TransactionPostingIntegrationTest extends TestCase
{
    /** @var PDO */
    private $pdo;

    /** @var PdoDbAdapter */
    private $db;

    /** @var DuplicateTransactionRepository */
    private $duplicateRepository;

    /** @var PostingTransactionRepository */
    private $transactionRepository;

    /** @var ArchiveRepository */
    private $archiveRepository;

    /** @var PostingOrchestratorService */
    private $orchestrator;

    /** @var AdminReviewService */
    private $adminReviewService;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db = new PdoDbAdapter($this->pdo);

        $this->createSchema();

        $logger = new IntegrationLogger();

        $this->duplicateRepository = new DuplicateTransactionRepository(
            $this->db,
            'bi_transactions_dupe',
            'bi_posting_audit_log'
        );
        $this->transactionRepository = new PostingTransactionRepository($this->db, 'bi_transactions');
        $this->archiveRepository = new ArchiveRepository(
            $this->db,
            'bi_transactions_dupe',
            'bi_transactions_rejected_archive'
        );

        $reviewService = new DuplicateReviewService(
            $this->duplicateRepository,
            new IntegrationEventPublisher(),
            $logger
        );
        $this->adminReviewService = new AdminReviewService(
            $this->duplicateRepository,
            $reviewService,
            $logger
        );

        $archiveService = new ArchiveService(
            $this->duplicateRepository,
            $this->archiveRepository,
            $logger
        );

        $this->orchestrator = new PostingOrchestratorService(
            $this->duplicateRepository,
            $this->transactionRepository,
            new PostingEligibilityService(),
            new TransactionPostingService($this->duplicateRepository, $this->transactionRepository, $logger, $this->db),
            new ArchiveServiceAdapter($archiveService, 'reviewer@example.com'),
            new RetryPolicyService(),
            $logger,
            static function (int $seconds): void {
            }
        );
    }

    public function testApprovedDuplicateIsReviewedAndPostedIdempotently(): void
    {
        $duplicateId = $this->seedDuplicate('TXN-INT-001', 125.50);

        $this->adminReviewService->recordReviewDecision(
            new ReviewDecisionRequest($duplicateId, 'APPROVED', 'Matched invoice'),
            'reviewer@example.com'
        );

        $approved = $this->duplicateRepository->findById($duplicateId);
        $this->assertSame(DuplicateTransaction::STATUS_APPROVED, $approved->getDecisionStatus());

        $first = $this->orchestrator->executePosting($this->requestFor($approved));
        $this->assertTrue($first->isSuccessful());
        $this->assertNotNull($first->mainTransactionId);

        $second = $this->orchestrator->executePosting($this->requestFor($approved));
        $this->assertTrue($second->isSuccessful());
        $this->assertSame($first->mainTransactionId, $second->mainTransactionId);

        $this->assertSame(1, $this->countRows('bi_transactions'));
        $posted = $this->transactionRepository->findByCode('TXN-INT-001');
        $this->assertNotNull($posted);
        $this->assertSame((float) $posted->transactionAmount, 125.50);
        $this->assertSame('duplicate_review', $posted->source);

        $history = $this->duplicateRepository->getAuditHistory($duplicateId);
        $this->assertSame('POSTED', $history[0]['posted_status']);
        $this->assertSame('Posted to main transactions table', $history[0]['error_message']);
        $this->assertSame((int) $first->mainTransactionId, (int) $history[0]['main_transaction_id']);
    }

    public function testRepostRepairsMissingPostingAuditLink(): void
    {
        $duplicateId = $this->seedDuplicate('TXN-INT-006', 66.00);

        $this->adminReviewService->recordReviewDecision(
            new ReviewDecisionRequest($duplicateId, 'APPROVED', 'Matched invoice'),
            'reviewer@example.com'
        );

        $approved = $this->duplicateRepository->findById($duplicateId);
        $first = $this->orchestrator->executePosting($this->requestFor($approved));
        $this->assertTrue($first->isSuccessful());

        $this->pdo->exec('DELETE FROM bi_posting_audit_log WHERE duplicate_id = ' . $duplicateId);

        $second = $this->orchestrator->executePosting($this->requestFor($approved));
        $this->assertTrue($second->isSuccessful());
        $this->assertSame($first->mainTransactionId, $second->mainTransactionId);
        $this->assertSame(1, $this->countRows('bi_transactions'));

        $history = $this->duplicateRepository->getAuditHistory($duplicateId);
        $this->assertCount(1, $history);
        $this->assertSame('POSTED', $history[0]['posted_status']);
        $this->assertSame((int) $first->mainTransactionId, (int) $history[0]['main_transaction_id']);
    }

    public function testAuditFailureRollsBackInsertedMainTransaction(): void
    {
        $duplicateId = $this->seedDuplicate('TXN-INT-007', 77.00);
        $duplicate = $this->duplicateRepository->findById($duplicateId);
        $duplicate->approve('reviewer@example.com', 'Approved');
        $this->duplicateRepository->update($duplicate);

        $this->pdo->exec('DROP TABLE bi_posting_audit_log');

        $result = $this->orchestrator->executePosting($this->requestFor($duplicate));

        $this->assertTrue($result->isFailed());
        $this->assertSame(0, $this->countRows('bi_transactions'));
    }

    public function testBatchPostingPostsAllApprovedDuplicates(): void
    {
        foreach (['TXN-BATCH-001', 'TXN-BATCH-002'] as $code) {
            $duplicateId = $this->seedDuplicate($code, 20.00);
            $duplicate = $this->duplicateRepository->findById($duplicateId);
            $duplicate->approve('reviewer@example.com', 'Approved');
            $this->duplicateRepository->update($duplicate);
        }

        $results = $this->orchestrator->executeBatch(10);

        $this->assertCount(2, $results);
        $this->assertSame(2, count(array_filter($results, static function ($result): bool {
            return $result->isSuccessful();
        })));
        $this->assertSame(2, $this->countRows('bi_transactions'));
        $this->assertSame(2, $this->countRows('bi_posting_audit_log'));
    }

    public function testRepeatedBatchPostingDoesNotDuplicateTransactions(): void
    {
        foreach (['TXN-BATCH-003', 'TXN-BATCH-004'] as $code) {
            $duplicateId = $this->seedDuplicate($code, 30.00);
            $duplicate = $this->duplicateRepository->findById($duplicateId);
            $duplicate->approve('reviewer@example.com', 'Approved');
            $this->duplicateRepository->update($duplicate);
        }

        $first = $this->orchestrator->executeBatch(10);
        $second = $this->orchestrator->executeBatch(10);

        $this->assertCount(2, $first);
        $this->assertCount(2, $second);
        $this->assertSame(2, $this->countRows('bi_transactions'));
        $this->assertSame(2, $this->countRows('bi_posting_audit_log'));
        $this->assertSame(
            (int) $first[0]->mainTransactionId,
            (int) $second[0]->mainTransactionId
        );
    }

    public function testRejectedDuplicateIsArchivedAndNotPosted(): void
    {
        $duplicateId = $this->seedDuplicate('TXN-INT-002', 80.00);

        $this->adminReviewService->recordReviewDecision(
            new ReviewDecisionRequest($duplicateId, 'REJECTED', 'Already imported'),
            'reviewer@example.com'
        );

        $rejected = $this->duplicateRepository->findById($duplicateId);
        $result = $this->orchestrator->executePosting($this->requestFor($rejected));

        $this->assertTrue($result->isSkipped());
        $this->assertSame(0, $this->countRows('bi_transactions'));
        $this->assertSame(1, $this->archiveRepository->countByStatus('REJECTED'));

        $archived = $this->archiveRepository->findArchived(['status' => 'REJECTED']);
        $this->assertSame('TXN-INT-002', $archived['items'][0]['transaction_code']);
        $this->assertSame('Already imported', $archived['items'][0]['reason']);
    }

    public function testInvestigateDuplicateIsArchivedForInvestigation(): void
    {
        $duplicateId = $this->seedDuplicate('TXN-INT-003', 45.00);

        $this->adminReviewService->recordReviewDecision(
            new ReviewDecisionRequest($duplicateId, 'INVESTIGATE', 'Needs account review'),
            'reviewer@example.com'
        );

        $investigate = $this->duplicateRepository->findById($duplicateId);
        $result = $this->orchestrator->executePosting($this->requestFor($investigate));

        $this->assertTrue($result->isSkipped());
        $this->assertSame(0, $this->countRows('bi_transactions'));
        $this->assertSame(1, $this->archiveRepository->countByStatus('INVESTIGATE'));

        $archived = $this->archiveRepository->findArchived(['status' => 'INVESTIGATE']);
        $this->assertSame('Needs account review', $archived['items'][0]['notes']);
    }

    public function testPendingDuplicateIsHeldWithoutArchiveOrPosting(): void
    {
        $duplicateId = $this->seedDuplicate('TXN-INT-004', 10.00);
        $pending = $this->duplicateRepository->findById($duplicateId);

        $result = $this->orchestrator->executePosting($this->requestFor($pending));

        $this->assertTrue($result->isHeld());
        $this->assertSame('Awaiting review completion', $result->errorMessage);
        $this->assertSame(0, $this->countRows('bi_transactions'));
        $this->assertSame(0, $this->archiveRepository->countByStatus('REJECTED'));
        $this->assertSame(0, $this->archiveRepository->countByStatus('INVESTIGATE'));
    }

    public function testPostingFailureIsReportedAfterRetryBudgetIsExhausted(): void
    {
        $duplicateId = $this->seedDuplicate('TXN-INT-005', 55.00);
        $duplicate = $this->duplicateRepository->findById($duplicateId);
        $duplicate->approve('reviewer@example.com', 'Approved');
        $this->duplicateRepository->update($duplicate);

        $this->pdo->exec('DROP TABLE bi_transactions');

        $result = $this->orchestrator->executePosting($this->requestFor($duplicate));
        $this->assertTrue($result->isFailed());
        $this->assertStringContainsString('Failed to post duplicate', (string) $result->errorMessage);

        $policy = new RetryPolicyService();
        $this->assertSame(5, $policy->calculateBackoff(1));
        $this->assertSame(10, $policy->calculateBackoff(2));
        $this->assertSame(20, $policy->calculateBackoff(3));
        $this->assertSame(-1, $policy->calculateBackoff(4));
    }

    private function seedDuplicate(string $code, float $amount): int
    {
        return $this->duplicateRepository->save(DuplicateTransaction::fromDatabaseRow([
            'duplicate_id' => 0,
            'transaction_code' => $code,
            'trans_date' => '2026-04-01',
            'amount' => $amount,
            'counterparty_name' => 'Integration Vendor',
            'description' => 'Integration description',
            'reference_number' => 'REF-' . $code,
            'bank_account_id' => 1,
            'partner_type' => 'SUPPLIER',
            'bank_code' => 'ACC-INT',
            'matched_to_code' => 'MATCH-' . $code,
            'confidence_score' => 95.0,
            'match_type' => 'EXACT_MATCH',
            'decision_status' => 'PENDING',
            'decided_by' => null,
            'decided_at' => null,
            'reason' => null,
            'notes' => null,
            'created_at' => '2026-04-01 00:00:00',
            'updated_at' => '2026-04-01 00:00:00',
        ]));
    }

    private function requestFor(DuplicateTransaction $duplicate): PostingRequestDTO
    {
        return new PostingRequestDTO(
            $duplicate->getDuplicateId(),
            $duplicate->getTransactionCode(),
            $duplicate->getAmount(),
            $duplicate->getDecisionStatus(),
            (string) ($duplicate->getDecidedBy() ?? 'reviewer@example.com'),
            new DateTimeImmutable('2026-04-02 09:00:00'),
            (string) ($duplicate->getReason() ?? '')
        );
    }

    private function countRows(string $table): int
    {
        $statement = $this->pdo->query('SELECT COUNT(*) FROM ' . $table);
        return (int) $statement->fetchColumn();
    }

    private function createSchema(): void
    {
        $this->pdo->exec(
            'CREATE TABLE bi_transactions_dupe (
                duplicate_id INTEGER PRIMARY KEY AUTOINCREMENT,
                transaction_code TEXT NOT NULL,
                trans_date TEXT NOT NULL,
                amount REAL NOT NULL,
                counterparty_name TEXT NOT NULL,
                description TEXT NULL,
                reference_number TEXT NULL,
                bank_account_id INTEGER NOT NULL,
                partner_type TEXT NULL,
                bank_code TEXT NULL,
                matched_to_code TEXT NULL,
                confidence_score REAL NULL,
                match_type TEXT NULL,
                decision_status TEXT NOT NULL DEFAULT "PENDING",
                decided_by TEXT NULL,
                decided_at TEXT NULL,
                reason TEXT NULL,
                notes TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE bi_posting_audit_log (
                audit_id INTEGER PRIMARY KEY AUTOINCREMENT,
                duplicate_id INTEGER NOT NULL,
                transaction_code TEXT NOT NULL,
                main_transaction_id INTEGER NULL,
                posting_status TEXT NOT NULL,
                actor TEXT NOT NULL,
                message TEXT NULL,
                retry_count INTEGER NOT NULL DEFAULT 0,
                posted_at TEXT NOT NULL,
                created_at TEXT NULL
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE bi_transactions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                smt_id INTEGER NULL,
                valueTimestamp TEXT NULL,
                entryTimestamp TEXT NULL,
                account TEXT NULL,
                accountName TEXT NULL,
                transactionType TEXT NULL,
                transactionCode TEXT NULL,
                transactionCodeDesc TEXT NULL,
                transactionDC TEXT NULL,
                transactionAmount REAL NULL,
                transactionTitle TEXT NULL,
                status INTEGER NULL,
                matchinfo TEXT NULL,
                fitid TEXT NULL,
                merchant TEXT NULL,
                category TEXT NULL,
                memo TEXT NULL,
                source TEXT NULL,
                duplicate_id INTEGER NULL,
                decision_status TEXT NULL
            )'
        );

        $this->pdo->exec(
            'CREATE TABLE bi_transactions_rejected_archive (
                archive_id INTEGER PRIMARY KEY AUTOINCREMENT,
                duplicate_id INTEGER NOT NULL UNIQUE,
                transaction_code TEXT NOT NULL,
                status TEXT NOT NULL,
                reason TEXT NULL,
                notes TEXT NULL,
                snapshot_json TEXT NULL,
                archived_by TEXT NOT NULL,
                archived_at TEXT NOT NULL,
                created_at TEXT NULL
            )'
        );
    }
}

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class IntegrationLogger extends AbstractLogger implements ILogger
{
    public function log($level, $message, array $context = []): void
    {
    }
}

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class IntegrationEventPublisher implements IEventPublisher
{
    /** @var DomainEvent[] */
    public $events = [];

    public function publish(DomainEvent $event): void
    {
        $this->events[] = $event;
    }
}
