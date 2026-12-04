<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Services\Posting;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Ksfraser\FaBankImport\Import\Services\Archive\ArchiveService;
use Ksfraser\FaBankImport\Import\Services\Posting\ArchiveServiceAdapter;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\PostingRequestDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\PostingEligibilityService;
use Ksfraser\FaBankImport\Import\Services\Posting\PostingOrchestratorService;
use Ksfraser\FaBankImport\Import\Services\Posting\RetryPolicyService;
use Ksfraser\FaBankImport\Import\Services\Posting\TransactionPostingService;
use Ksfraser\FaBankImport\Import\Services\Review\DTOs\QueryFilters;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\Interfaces\ITransactionRepository;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;

/**
 * Exercises the orchestrator against the real posting services.
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class PostingCoreServicesTest extends TestCase
{
    public function testOrchestratorPostsApprovedDuplicateThroughRealServices(): void
    {
        $logger = new CoreFakeLogger();
        $duplicateRepository = new CoreFakeDuplicateRepository();
        $duplicateRepository->add($this->makeDuplicate(42, 'APPROVED', 'reviewer@example.com'));
        $transactionRepository = new CoreFakeTransactionRepository(500);
        $archiveRepository = new CoreFakeArchiveRepository();

        $orchestrator = $this->makeOrchestrator(
            $logger,
            $duplicateRepository,
            $transactionRepository,
            $archiveRepository
        );

        $result = $orchestrator->executePosting($this->makeRequest(42, 'APPROVED'));

        $this->assertSame('POSTED', $result->status);
        $this->assertSame(500, $result->mainTransactionId);
        $this->assertCount(1, $transactionRepository->created);
        $this->assertSame('duplicate_review', $transactionRepository->created[0]['source']);
        $this->assertSame(42, $transactionRepository->created[0]['duplicate_id']);
        $this->assertSame('POSTED', $duplicateRepository->audit[0]['status']);
        $this->assertSame(500, $duplicateRepository->audit[0]['main_transaction_id']);
    }

    public function testOrchestratorArchivesRejectedDuplicateThroughRealServices(): void
    {
        $logger = new CoreFakeLogger();
        $duplicateRepository = new CoreFakeDuplicateRepository();
        $duplicateRepository->add($this->makeDuplicate(43, 'REJECTED', 'reviewer@example.com'));
        $transactionRepository = new CoreFakeTransactionRepository(500);
        $archiveRepository = new CoreFakeArchiveRepository();

        $orchestrator = $this->makeOrchestrator(
            $logger,
            $duplicateRepository,
            $transactionRepository,
            $archiveRepository
        );

        $result = $orchestrator->executePosting($this->makeRequest(43, 'REJECTED'));

        $this->assertSame('SKIPPED', $result->status);
        $this->assertSame([], $transactionRepository->created);
        $this->assertCount(1, $archiveRepository->archived);
        $this->assertSame('REJECTED', $archiveRepository->archived[0]['status']);
        $this->assertSame(43, $archiveRepository->archived[0]['duplicate_id']);
    }

    public function testOrchestratorHoldsPendingDuplicateThroughRealServices(): void
    {
        $logger = new CoreFakeLogger();
        $duplicateRepository = new CoreFakeDuplicateRepository();
        $duplicateRepository->add($this->makeDuplicate(44, 'PENDING', null));
        $transactionRepository = new CoreFakeTransactionRepository(500);
        $archiveRepository = new CoreFakeArchiveRepository();

        $orchestrator = $this->makeOrchestrator(
            $logger,
            $duplicateRepository,
            $transactionRepository,
            $archiveRepository
        );

        $result = $orchestrator->executePosting($this->makeRequest(44, 'PENDING'));

        $this->assertSame('HELD', $result->status);
        $this->assertSame([], $transactionRepository->created);
        $this->assertSame([], $archiveRepository->archived);
    }

    private function makeOrchestrator(
        LoggerInterface $logger,
        IDuplicateTransactionRepository $duplicateRepository,
        ITransactionRepository $transactionRepository,
        CoreFakeArchiveRepository $archiveRepository
    ): PostingOrchestratorService {
        $archiveService = new ArchiveService($duplicateRepository, $archiveRepository, $logger);

        return new PostingOrchestratorService(
            $duplicateRepository,
            $transactionRepository,
            new PostingEligibilityService(),
            new TransactionPostingService($duplicateRepository, $transactionRepository, $logger),
            new ArchiveServiceAdapter($archiveService),
            new RetryPolicyService(),
            $logger
        );
    }

    private function makeRequest(int $duplicateId, string $status): PostingRequestDTO
    {
        return new PostingRequestDTO(
            $duplicateId,
            'TXN' . $duplicateId,
            1000.0,
            $status,
            'reviewer@example.com',
            new DateTimeImmutable('2026-04-09'),
            'Decision reason'
        );
    }

    private function makeDuplicate(int $id, string $status, ?string $decidedBy): DuplicateTransaction
    {
        return DuplicateTransaction::fromDatabaseRow([
            'duplicate_id' => $id,
            'transaction_code' => 'TXN' . $id,
            'trans_date' => '2026-04-01',
            'amount' => 1000.0,
            'counterparty_name' => 'Vendor A',
            'description' => 'Invoice ' . $id,
            'bank_account_id' => 1,
            'partner_type' => 'SUPPLIER',
            'matched_to_code' => 'MATCH-' . $id,
            'confidence_score' => 95.0,
            'match_type' => 'EXACT_MATCH',
            'decision_status' => $status,
            'created_at' => '2026-04-08',
            'updated_at' => '2026-04-09',
            'decided_by' => $decidedBy,
            'decided_at' => $decidedBy !== null ? '2026-04-09' : null,
            'reason' => 'Decision reason',
        ]);
    }
}

final class CoreFakeDuplicateRepository implements IDuplicateTransactionRepository
{
    /** @var array<int,DuplicateTransaction> */
    private $duplicates = [];

    /** @var array<int,array<string,mixed>> */
    public $audit = [];

    public function add(DuplicateTransaction $duplicate): void
    {
        $this->duplicates[$duplicate->getDuplicateId()] = $duplicate;
    }

    public function save(DuplicateTransaction $entity): int
    {
        $this->add($entity);
        return $entity->getDuplicateId();
    }

    public function findById(int $id): DuplicateTransaction
    {
        if (!isset($this->duplicates[$id])) {
            throw new \RuntimeException("Duplicate {$id} not found");
        }

        return $this->duplicates[$id];
    }

    public function update(DuplicateTransaction $entity): void
    {
        $this->add($entity);
    }

    public function findPendingWithFilters(QueryFilters $filters): array
    {
        return [];
    }

    public function countPendingWithFilters(QueryFilters $filters): int
    {
        return 0;
    }

    public function findApprovedForPosting(int $limit): array
    {
        return [];
    }

    public function getAuditHistory(int $duplicateId): array
    {
        return [];
    }

    public function auditDecision(
        int $transactionId,
        string $newStatus,
        string $decidedBy,
        DateTimeImmutable $decidedAt,
        ?string $reason,
        ?string $notes,
        ?int $mainTransactionId = null
    ): void {
        $this->audit[] = [
            'duplicate_id' => $transactionId,
            'status' => $newStatus,
            'decided_by' => $decidedBy,
            'decided_at' => $decidedAt,
            'reason' => $reason,
            'notes' => $notes,
            'main_transaction_id' => $mainTransactionId,
        ];
    }
}

final class CoreFakeTransactionRepository implements ITransactionRepository
{
    /** @var array<int,array<string,mixed>> */
    public $created = [];

    /** @var int */
    private $nextId;

    public function __construct(int $nextId)
    {
        $this->nextId = $nextId;
    }

    public function create($entity): int
    {
        $this->created[] = $entity;
        return $this->nextId++;
    }

    public function update($entity): bool
    {
        return true;
    }

    public function delete($id): bool
    {
        return true;
    }

    public function findById($id): ?object
    {
        return null;
    }

    public function findByCode(string $code): ?object
    {
        return null;
    }
}

final class CoreFakeArchiveRepository
{
    /** @var array<int,array<string,mixed>> */
    public $archived = [];

    public function archive(int $duplicateId, string $status, string $reason, string $archivedBy): void
    {
        $this->archived[] = [
            'duplicate_id' => $duplicateId,
            'status' => $status,
            'reason' => $reason,
            'archived_by' => $archivedBy,
        ];
    }
}

final class CoreFakeLogger implements LoggerInterface
{
    public function emergency($message, array $context = []): void
    {
    }

    public function alert($message, array $context = []): void
    {
    }

    public function critical($message, array $context = []): void
    {
    }

    public function error($message, array $context = []): void
    {
    }

    public function warning($message, array $context = []): void
    {
    }

    public function notice($message, array $context = []): void
    {
    }

    public function info($message, array $context = []): void
    {
    }

    public function debug($message, array $context = []): void
    {
    }

    public function log($level, $message, array $context = []): void
    {
    }
}
