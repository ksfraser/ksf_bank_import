<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Services\Posting;

use DateTimeImmutable;
use ksfraser\CommonDb\Contract\DbConnectionInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Ksfraser\FaBankImport\Import\Exceptions\PostingException;
use Ksfraser\FaBankImport\Import\Services\Posting\TransactionPostingService;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\Interfaces\ITransactionRepository;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class TransactionPostingServiceTest extends TestCase
{
    public function testApprovedDuplicateIsInsertedAndAudited(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED', 'reviewer@example.com', 'Invoice 1');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())
            ->method('findById')
            ->with(42)
            ->willReturn($duplicate);

        $transactionRepository->expects($this->once())
            ->method('findByCode')
            ->with('TXN001')
            ->willReturn(null);

        $transactionRepository->expects($this->once())
            ->method('create')
            ->with($this->callback(function (array $data): bool {
                $this->assertSame(0, $data['smt_id']);
                $this->assertSame('2026-04-01', $data['valueTimestamp']);
                $this->assertSame('1', $data['account']);
                $this->assertSame('Vendor A', $data['accountName']);
                $this->assertSame('TXN001', $data['transactionCode']);
                $this->assertSame('C', $data['transactionDC']);
                $this->assertSame(1000.0, $data['transactionAmount']);
                $this->assertSame('Invoice 1', $data['transactionTitle']);
                $this->assertSame(0, $data['status']);
                $this->assertSame('duplicate_review:42', $data['matchinfo']);
                $this->assertSame('MATCH-1', $data['fitid']);
                $this->assertSame('SUPPLIER', $data['category']);
                $this->assertSame('Invoice 1', $data['memo']);
                $this->assertSame('duplicate_review', $data['source']);
                $this->assertSame(42, $data['duplicate_id']);
                $this->assertSame('APPROVED', $data['decision_status']);
                return true;
            }))
            ->willReturn(123);

        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->with(
                42,
                'POSTED',
                'reviewer@example.com',
                $this->isInstanceOf(DateTimeImmutable::class),
                'Posted to main transactions table',
                null
            );

        $logger->expects($this->once())->method('info');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->assertSame(123, $service->copyApprovedTransaction(42, '  TXN001  ', 1000.0, 'APPROVED'));
    }

    public function testExistingTransactionWithoutAuditLinkIsRepaired(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(new class {
            public function getId(): int
            {
                return 77;
            }
        });
        $transactionRepository->expects($this->never())->method('create');
        $duplicateRepository->expects($this->once())->method('getAuditHistory')->with(42)->willReturn([]);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->with(
                42,
                'POSTED',
                'reviewer@example.com',
                $this->isInstanceOf(DateTimeImmutable::class),
                'Posted to main transactions table',
                null,
                77
            );
        $logger->expects($this->exactly(2))->method('info');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->assertSame(77, $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED'));
    }

    public function testExistingTransactionIdCanBeReadFromPublicPropertyAndCompletedLinkIsNotDuplicated(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $existing = new \stdClass();
        $existing->id = 88;

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn($existing);
        $transactionRepository->expects($this->never())->method('create');
        $duplicateRepository->expects($this->once())
            ->method('getAuditHistory')
            ->with(42)
            ->willReturn([
                [
                    'posted_status' => 'POSTED',
                    'main_transaction_id' => 88,
                ],
            ]);
        $duplicateRepository->expects($this->never())->method('auditDecision');
        $logger->expects($this->once())->method('info');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->assertSame(88, $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED'));
    }

    public function testExistingTransactionWithStaleAuditLinkIsRepaired(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(new class {
            public function getId(): int
            {
                return 88;
            }
        });
        $transactionRepository->expects($this->never())->method('create');
        $duplicateRepository->expects($this->once())
            ->method('getAuditHistory')
            ->with(42)
            ->willReturn([
                [
                    'posted_status' => 'POSTED',
                    'main_transaction_id' => 77,
                ],
            ]);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->with(
                42,
                'POSTED',
                'reviewer@example.com',
                $this->isInstanceOf(DateTimeImmutable::class),
                'Posted to main transactions table',
                null,
                88
            );

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->assertSame(88, $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED'));
    }

    public function testExistingTransactionWithoutUsableIdFails(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(new \stdClass());
        $transactionRepository->expects($this->never())->method('create');
        $duplicateRepository->expects($this->never())->method('auditDecision');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('has no usable id');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testInvalidDuplicateIdFailsBeforeRepositoryAccess(): void
    {
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->never())->method('findById');
        $transactionRepository->expects($this->never())->method('findByCode');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('Duplicate ID must be greater than zero');

        $service->copyApprovedTransaction(0, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testEmptyTransactionCodeFailsBeforeRepositoryAccess(): void
    {
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->never())->method('findById');
        $transactionRepository->expects($this->never())->method('findByCode');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('Transaction code cannot be empty');

        $service->copyApprovedTransaction(42, '   ', 1000.0, 'APPROVED');
    }

    public function testNonPositiveAmountFailsBeforeRepositoryAccess(): void
    {
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->never())->method('findById');
        $transactionRepository->expects($this->never())->method('findByCode');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('Transaction amount must be greater than zero');

        $service->copyApprovedTransaction(42, 'TXN001', 0.0, 'APPROVED');
    }

    public function testNonApprovedDecisionStatusFailsBeforeRepositoryAccess(): void
    {
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->never())->method('findById');
        $transactionRepository->expects($this->never())->method('findByCode');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('Only APPROVED duplicates can be posted');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'REJECTED');
    }

    public function testDuplicateNotApprovedInStorageFails(): void
    {
        $duplicate = $this->makeDuplicate('PENDING');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->never())->method('findByCode');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('is not APPROVED');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testRepositoryLookupFailureIsWrapped(): void
    {
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())
            ->method('findById')
            ->willThrowException(new \RuntimeException('database unavailable'));
        $logger->expects($this->once())->method('error');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('database unavailable');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testInvalidInsertIdFails(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $transactionRepository->expects($this->once())->method('create')->willReturn(0);
        $duplicateRepository->expects($this->never())->method('auditDecision');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('returned an invalid id');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testInsertFailureIsWrappedAndLogged(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $transactionRepository->expects($this->once())
            ->method('create')
            ->willThrowException(new \RuntimeException('constraint violation'));
        $duplicateRepository->expects($this->never())->method('auditDecision');
        $logger->expects($this->once())->method('error');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('constraint violation');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testAuditFailureIsWrappedAndLogged(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $transactionRepository->expects($this->once())->method('create')->willReturn(123);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->willThrowException(new \RuntimeException('audit unavailable'));
        $transactionRepository->expects($this->once())->method('delete')->with(123)->willReturn(true);
        $logger->expects($this->once())->method('warning');
        $logger->expects($this->once())->method('error');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('audit unavailable');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testAuditFailureAndRollbackFailureAreBothReported(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $transactionRepository->expects($this->once())->method('create')->willReturn(123);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->willThrowException(new \RuntimeException('audit unavailable'));
        $transactionRepository->expects($this->once())
            ->method('delete')
            ->with(123)
            ->willThrowException(new \RuntimeException('delete unavailable'));
        $logger->expects($this->exactly(2))->method('error');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('audit unavailable');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testAuditFailureAndRollbackNoDeletionAreBothReported(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $transactionRepository->expects($this->once())->method('create')->willReturn(123);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->willThrowException(new \RuntimeException('audit unavailable'));
        $transactionRepository->expects($this->once())->method('delete')->with(123)->willReturn(false);
        $logger->expects($this->exactly(2))->method('error');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('audit unavailable');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testSuppliedConnectionWrapsInsertAndAuditInTransaction(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);
        $db = $this->createMock(DbConnectionInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $db->expects($this->once())->method('beginTransaction');
        $db->expects($this->once())->method('commit');
        $db->expects($this->never())->method('rollBack');
        $transactionRepository->expects($this->once())->method('create')->willReturn(123);
        $duplicateRepository->expects($this->once())->method('auditDecision');
        $transactionRepository->expects($this->never())->method('delete');
        $logger->expects($this->once())->method('info');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger, $db);

        $this->assertSame(123, $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED'));
    }

    public function testAuditFailureRollsBackSuppliedConnectionInsteadOfDeleting(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);
        $db = $this->createMock(DbConnectionInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $db->expects($this->once())->method('beginTransaction');
        $db->expects($this->once())->method('rollBack');
        $db->expects($this->never())->method('commit');
        $transactionRepository->expects($this->once())->method('create')->willReturn(123);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->willThrowException(new \RuntimeException('audit unavailable'));
        $transactionRepository->expects($this->never())->method('delete');
        $logger->expects($this->once())->method('warning');
        $logger->expects($this->once())->method('error');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger, $db);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('audit unavailable');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testCommitFailureRollsBackSuppliedConnectionAndReportsRollbackFailure(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED');
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);
        $db = $this->createMock(DbConnectionInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $db->expects($this->once())->method('beginTransaction');
        $db->expects($this->once())->method('commit')->willThrowException(new \RuntimeException('commit failed'));
        $db->expects($this->once())->method('rollBack')->willThrowException(new \RuntimeException('rollback failed'));
        $transactionRepository->expects($this->once())->method('create')->willReturn(123);
        $duplicateRepository->expects($this->once())->method('auditDecision');
        $transactionRepository->expects($this->never())->method('delete');
        $logger->expects($this->exactly(2))->method('error');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger, $db);

        $this->expectException(PostingException::class);
        $this->expectExceptionMessage('commit failed');

        $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED');
    }

    public function testMissingDecidedByUsesSystemActor(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED', null);
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $transactionRepository->expects($this->once())->method('create')->willReturn(123);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->with(42, 'POSTED', 'system', $this->isInstanceOf(DateTimeImmutable::class));

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->assertSame(123, $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED'));
    }

    public function testMissingDescriptionUsesCounterpartyFallback(): void
    {
        $duplicate = $this->makeDuplicate('APPROVED', 'reviewer@example.com', null);
        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $transactionRepository = $this->createMock(ITransactionRepository::class);
        $logger = $this->createMock(LoggerInterface::class);

        $duplicateRepository->expects($this->once())->method('findById')->willReturn($duplicate);
        $transactionRepository->expects($this->once())->method('findByCode')->willReturn(null);
        $transactionRepository->expects($this->once())
            ->method('create')
            ->with($this->callback(function (array $data): bool {
                $this->assertSame('Vendor A', $data['transactionTitle']);
                $this->assertNull($data['memo']);
                return true;
            }))
            ->willReturn(123);
        $duplicateRepository->expects($this->once())->method('auditDecision');

        $service = new TransactionPostingService($duplicateRepository, $transactionRepository, $logger);

        $this->assertSame(123, $service->copyApprovedTransaction(42, 'TXN001', 1000.0, 'APPROVED'));
    }

    private function makeDuplicate(
        string $status = 'APPROVED',
        ?string $decidedBy = 'reviewer@example.com',
        ?string $description = 'Invoice 1'
    ): DuplicateTransaction {
        return DuplicateTransaction::fromDatabaseRow([
            'duplicate_id' => 42,
            'transaction_code' => 'TXN001',
            'trans_date' => '2026-04-01',
            'amount' => 1000.0,
            'counterparty_name' => 'Vendor A',
            'description' => $description,
            'bank_account_id' => 1,
            'partner_type' => 'SUPPLIER',
            'matched_to_code' => 'MATCH-1',
            'confidence_score' => 95.0,
            'match_type' => 'EXACT_MATCH',
            'decision_status' => $status,
            'created_at' => '2026-04-08',
            'updated_at' => '2026-04-09',
            'decided_by' => $decidedBy,
            'decided_at' => $decidedBy !== null ? '2026-04-09' : null,
            'reason' => 'False positive',
        ]);
    }
}
