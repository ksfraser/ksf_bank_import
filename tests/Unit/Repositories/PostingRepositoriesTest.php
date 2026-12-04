<?php

declare(strict_types=1);

namespace Tests\Unit\Repositories;

use DateTimeImmutable;
use ksfraser\CommonDb\Adapter\PdoDbAdapter;
use Ksfraser\FaBankImport\Import\Exceptions\EntityNotFoundException;
use Ksfraser\FaBankImport\Import\Services\Review\DTOs\QueryFilters;
use Ksfraser\FaBankImport\Repositories\ArchiveRepository;
use Ksfraser\FaBankImport\Repositories\DuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\PostingTransactionRepository;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class PostingRepositoriesTest extends TestCase
{
    /** @var PDO */
    private $pdo;

    /** @var PdoDbAdapter */
    private $db;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db = new PdoDbAdapter($this->pdo);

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

    public function testDuplicateRepositorySaveInsertUpdateAndFind(): void
    {
        $repository = new DuplicateTransactionRepository($this->db, 'bi_transactions_dupe', 'bi_posting_audit_log');
        $entity = $this->duplicate('TXN-1', '2026-01-10', 100.0, 'Vendor A');

        $id = $repository->save($entity);
        $this->assertSame(1, $id);

        $loaded = $repository->findById($id);
        $this->assertSame('TXN-1', $loaded->getTransactionCode());
        $this->assertSame(DuplicateTransaction::STATUS_PENDING, $loaded->getDecisionStatus());

        $loaded->approve('alice', 'ok');
        $repository->update($loaded);

        $updated = $repository->findById($id);
        $this->assertSame(DuplicateTransaction::STATUS_APPROVED, $updated->getDecisionStatus());
        $this->assertSame('alice', $updated->getDecidedBy());

        $updated->setDescription('changed');
        $this->assertSame($id, $repository->save($updated));
        $this->assertSame('changed', $repository->findById($id)->getDescription());
    }

    public function testDuplicateRepositoryUpdateRejectsMissingId(): void
    {
        $repository = new DuplicateTransactionRepository($this->db, 'bi_transactions_dupe', 'bi_posting_audit_log');
        $entity = $this->duplicate('TXN-2', '2026-01-10', 10.0, 'Vendor B');

        $this->expectException(\InvalidArgumentException::class);
        $repository->update($entity);
    }

    public function testDuplicateRepositoryFindByIdThrowsWhenMissing(): void
    {
        $repository = new DuplicateTransactionRepository($this->db, 'bi_transactions_dupe', 'bi_posting_audit_log');

        $this->expectException(EntityNotFoundException::class);
        $repository->findById(999);
    }

    public function testDuplicateRepositoryFiltersAndPagination(): void
    {
        $repository = new DuplicateTransactionRepository($this->db, 'bi_transactions_dupe', 'bi_posting_audit_log');
        $repository->save($this->duplicate('TXN-10', '2026-02-01', 50.0, 'Alpha', 'ACC-1', 90.0));
        $repository->save($this->duplicate('TXN-11', '2026-02-02', 150.0, 'Beta', 'ACC-2', 70.0));

        $filters = new QueryFilters(
            '2026-02-01',
            '2026-02-28',
            40.0,
            200.0,
            null,
            60.0,
            'ACC-1',
            'Alpha',
            1,
            25
        );

        $rows = $repository->findPendingWithFilters($filters);
        $this->assertCount(1, $rows);
        $this->assertSame('TXN-10', $rows[0]->getTransactionCode());
        $this->assertSame(1, $repository->countPendingWithFilters($filters));

        $all = $repository->findPendingWithFilters(new QueryFilters());
        $this->assertCount(2, $all);
    }

    public function testDuplicateRepositoryApprovedPostingAndAuditHistory(): void
    {
        $repository = new DuplicateTransactionRepository($this->db, 'bi_transactions_dupe', 'bi_posting_audit_log');
        $repository->save($this->duplicate('TXN-20', '2026-03-01', 20.0, 'Gamma'));
        $approved = $repository->findById(1);
        $approved->approve('bob', 'approved');
        $repository->update($approved);

        $repository->auditDecision(
            1,
            'POSTED',
            'bob',
            new DateTimeImmutable('2026-03-02 10:00:00'),
            'Posted',
            null,
            99
        );
        $repository->auditDecision(
            1,
            'INVESTIGATE',
            'bob',
            new DateTimeImmutable('2026-03-01 09:00:00'),
            null,
            'Needs review'
        );

        $this->assertCount(1, $repository->findApprovedForPosting(0));
        $history = $repository->getAuditHistory(1);
        $this->assertCount(2, $history);
        $this->assertSame('POSTED', $history[0]['posted_status']);
        $this->assertSame('Posted', $history[0]['error_message']);
        $this->assertSame(99, (int) $history[0]['main_transaction_id']);
        $this->assertNull($history[1]['main_transaction_id']);
        $this->assertSame('Needs review', $history[1]['error_message']);
    }

    public function testPostingTransactionRepositoryCrud(): void
    {
        $repository = new PostingTransactionRepository($this->db, 'bi_transactions');
        $id = $repository->create([
            'transactionCode' => 'TXN-30',
            'transactionAmount' => 30.0,
            'source' => 'duplicate_review',
        ]);

        $this->assertSame(1, $id);
        $this->assertSame('TXN-30', $repository->findById($id)->transactionCode);
        $this->assertSame('TXN-30', $repository->findByCode('TXN-30')->transactionCode);
        $this->assertNull($repository->findById(999));
        $this->assertNull($repository->findByCode('MISSING'));

        $this->assertTrue($repository->update(['id' => $id, 'transactionAmount' => 31.0]));
        $this->assertSame(31.0, (float) $repository->findById($id)->transactionAmount);

        $this->assertTrue($repository->delete($id));
        $this->assertNull($repository->findById($id));
    }

    public function testPostingTransactionRepositoryRejectsInvalidInput(): void
    {
        $repository = new PostingTransactionRepository($this->db, 'bi_transactions');

        try {
            $repository->create([]);
            $this->fail('Expected invalid create data to throw');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame('Transaction data must be a non-empty array', $e->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $repository->update(['transactionAmount' => 1.0]);
    }

    public function testPostingTransactionRepositoryRejectsEmptyUpdateAfterIdRemoval(): void
    {
        $repository = new PostingTransactionRepository($this->db, 'bi_transactions');

        $this->expectException(\InvalidArgumentException::class);
        $repository->update(['id' => 1]);
    }

    public function testArchiveRepositoryArchivesUpdatesAndQueries(): void
    {
        $duplicateRepository = new DuplicateTransactionRepository($this->db, 'bi_transactions_dupe', 'bi_posting_audit_log');
        $duplicateRepository->save($this->duplicate('TXN-40', '2026-04-01', 40.0, 'Delta'));
        $duplicateRepository->save($this->duplicate('TXN-41', '2026-04-02', 41.0, 'Epsilon'));

        $archive = new ArchiveRepository($this->db, 'bi_transactions_dupe', 'bi_transactions_rejected_archive');
        $archive->archive(1, 'REJECTED', 'Duplicate', 'alice');
        $archive->archive(2, 'INVESTIGATE', 'Check', 'bob');
        $archive->archive(1, 'REJECTED', 'Duplicate again', 'carol');

        $this->assertSame(1, $archive->countByStatus('REJECTED'));
        $this->assertSame(1, $archive->countByStatus('INVESTIGATE'));

        $filtered = $archive->findArchived(
            ['status' => 'REJECTED', 'date_from' => '2000-01-01', 'date_to' => '2099-01-01'],
            0,
            1000
        );
        $this->assertSame(1, $filtered['total']);
        $this->assertSame('carol', $filtered['items'][0]['archived_by']);

        $all = $archive->findArchived([], 1, 25);
        $this->assertSame(2, $all['total']);
        $this->assertCount(2, $all['items']);

        $record = $archive->findById((int) $filtered['items'][0]['archive_id']);
        $this->assertSame('TXN-40', $record['transaction_code']);
        $this->assertNull($archive->findById(999));
    }

    public function testArchiveRepositoryThrowsWhenDuplicateMissing(): void
    {
        $archive = new ArchiveRepository($this->db, 'bi_transactions_dupe', 'bi_transactions_rejected_archive');

        $this->expectException(EntityNotFoundException::class);
        $archive->archive(999, 'REJECTED', 'Missing', 'alice');
    }

    private function duplicate(
        string $code,
        string $date,
        float $amount,
        string $counterparty,
        string $bankCode = 'ACC-1',
        float $confidence = 80.0
    ): DuplicateTransaction {
        return DuplicateTransaction::fromDatabaseRow([
            'duplicate_id' => 0,
            'transaction_code' => $code,
            'trans_date' => $date,
            'amount' => $amount,
            'counterparty_name' => $counterparty,
            'description' => 'Description',
            'reference_number' => 'REF',
            'bank_account_id' => 1,
            'partner_type' => 'SUPPLIER',
            'bank_code' => $bankCode,
            'matched_to_code' => 'MATCH',
            'confidence_score' => $confidence,
            'match_type' => 'EXACT_MATCH',
            'decision_status' => 'PENDING',
            'decided_by' => null,
            'decided_at' => null,
            'reason' => null,
            'notes' => null,
            'created_at' => $date . ' 00:00:00',
            'updated_at' => $date . ' 00:00:00',
        ]);
    }
}
