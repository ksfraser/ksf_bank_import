<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Services\Posting;

use DateTimeImmutable;
use ksfraser\CommonDb\Contract\DbConnectionInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Ksfraser\FaBankImport\Import\Exceptions\PostingException;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcJournalPostingRequestDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcJournalPostingResultDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcSplitRow;
use Ksfraser\FaBankImport\Import\Services\Posting\GcJournalPostingService;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\Interfaces\IGcSplitRepository;

/**
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
final class GcJournalPostingServiceTest extends TestCase
{
    private function makeSplit(
        int $id,
        string $code,
        string $accountCode,
        string $accountName,
        float $amount,
        string $dc,
        ?string $memo = null,
        int $isBankSplit = 0,
        ?string $faGlAccount = null
    ): GcSplitRow {
        return new GcSplitRow(
            $id,
            $code,
            1,
            1,
            $accountCode,
            $accountName,
            $amount,
            $dc,
            $memo,
            $isBankSplit,
            $faGlAccount
        );
    }

    private function makeRequest(
        string $status = 'APPROVED',
        bool $gstFlag = false,
        array $splits = []
    ): GcJournalPostingRequestDTO {
        return new GcJournalPostingRequestDTO(
            42,
            'TXN-GC-001',
            100.0,
            $status,
            'reviewer@example.com',
            new DateTimeImmutable('2026-01-15'),
            $splits,
            $gstFlag,
            'GC import review'
        );
    }

    public function testApprovedGcJournalPostsSuccessfully(): void
    {
        $splits = [
            $this->makeSplit(1, 'TXN-GC-001', '1000', 'My Checking', 100.0, 'D', 'Payment from checking', 1, '1000'),
            $this->makeSplit(2, 'TXN-GC-001', '5000', 'Office Expense', 100.0, 'C', 'Office supplies', 0, '5000'),
        ];

        $request = $this->makeRequest('APPROVED', false, $splits);

        $splitRepository = $this->createMock(IGcSplitRepository::class);
        $splitRepository->expects($this->once())
            ->method('findSplitsByTransactionCode')
            ->with('TXN-GC-001')
            ->willReturn($splits);

        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->with(
                42,
                'POSTED',
                'reviewer@example.com',
                $this->isInstanceOf(DateTimeImmutable::class),
                'Posted as GC journal entry',
                null,
                $this->anything()
            );

        $db = $this->createMock(DbConnectionInterface::class);
        $db->expects($this->once())
            ->method('executeUpdate');
        $db->expects($this->once())
            ->method('lastInsertId')
            ->willReturn(123);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('info');

        $service = new GcJournalPostingService($splitRepository, $duplicateRepository, $db, $logger);

        $result = $service->postGcJournal($request);

        $this->assertTrue($result->isSuccessful());
        $this->assertSame(GcJournalPostingResultDTO::STATUS_SUCCESS, $result->status);
        $this->assertSame(42, $result->duplicateId);
        $this->assertSame('TXN-GC-001', $result->transactionCode);
        $this->assertSame(2, $result->jeLineCount);
        $this->assertSame(123, $result->mainTransactionId);
        $this->assertSame([], $result->unmappedSplitIds);
    }

    public function testGstFlagNotSetRollsGstIntoExpense(): void
    {
        $splits = [
            $this->makeSplit(1, 'TXN-GC-001', '1000', 'My Checking', 107.0, 'D', 'Payment from checking', 1, '1000'),
            $this->makeSplit(2, 'TXN-GC-001', '5000', 'Office Expense', 100.0, 'C', 'Office supplies', 0, '5000'),
            $this->makeSplit(3, 'TXN-GC-001', '2000', 'GST Collected', 7.0, 'C', 'GST 5%', 0, '2000'),
        ];

        // gstFlag = false: GST ($7) rolls into Office Expense line
        $request = $this->makeRequest('APPROVED', false, $splits);

        $splitRepository = $this->createMock(IGcSplitRepository::class);
        $splitRepository->expects($this->once())
            ->method('findSplitsByTransactionCode')
            ->with('TXN-GC-001')
            ->willReturn($splits);

        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything());

        $db = $this->createMock(DbConnectionInterface::class);
        $db->expects($this->once())->method('executeUpdate');
        $db->expects($this->once())->method('lastInsertId')->willReturn(123);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('info');

        $service = new GcJournalPostingService($splitRepository, $duplicateRepository, $db, $logger);

        $result = $service->postGcJournal($request);

        $this->assertTrue($result->isSuccessful());
        $this->assertSame(2, $result->jeLineCount);

        // JE lines: bank line + expense line (100 + 7 = 107). GST not posted separately.
        $this->assertSame('1000', $result->jeLines[0]['account']);
        $this->assertSame(107.0, $result->jeLines[0]['amount']);
        $this->assertSame('D', $result->jeLines[0]['dc']);

        $this->assertSame('5000', $result->jeLines[1]['account']);
        $this->assertSame(107.0, $result->jeLines[1]['amount']); // 100 + 7 GST rolled in
        $this->assertSame('C', $result->jeLines[1]['dc']);
    }

    public function testGstFlagSetPostsGstSeparately(): void
    {
        $splits = [
            $this->makeSplit(1, 'TXN-GC-001', '1000', 'My Checking', 107.0, 'D', 'Payment from checking', 1, '1000'),
            $this->makeSplit(2, 'TXN-GC-001', '5000', 'Office Expense', 100.0, 'C', 'Office supplies', 0, '5000'),
            $this->makeSplit(3, 'TXN-GC-001', '2000', 'GST Collected', 7.0, 'C', 'GST 5%', 0, '2000'),
        ];

        // gstFlag = true: GST posts as separate line
        $request = $this->makeRequest('APPROVED', true, $splits);

        $splitRepository = $this->createMock(IGcSplitRepository::class);
        $splitRepository->expects($this->once())
            ->method('findSplitsByTransactionCode')
            ->with('TXN-GC-001')
            ->willReturn($splits);

        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $duplicateRepository->expects($this->once())
            ->method('auditDecision')
            ->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->anything());

        $db = $this->createMock(DbConnectionInterface::class);
        $db->expects($this->once())->method('executeUpdate');
        $db->expects($this->once())->method('lastInsertId')->willReturn(123);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('info');

        $service = new GcJournalPostingService($splitRepository, $duplicateRepository, $db, $logger);

        $result = $service->postGcJournal($request);

        $this->assertTrue($result->isSuccessful());
        $this->assertSame(3, $result->jeLineCount);

        // JE lines: bank + expense + GST (all separate)
        $this->assertSame('1000', $result->jeLines[0]['account']);
        $this->assertSame(107.0, $result->jeLines[0]['amount']);

        $this->assertSame('5000', $result->jeLines[1]['account']);
        $this->assertSame(100.0, $result->jeLines[1]['amount']);

        $this->assertSame('2000', $result->jeLines[2]['account']);
        $this->assertSame(7.0, $result->jeLines[2]['amount']);
    }

    public function testUnmappedSplitsBlockPosting(): void
    {
        $splits = [
            $this->makeSplit(1, 'TXN-GC-001', '1000', 'My Checking', 100.0, 'D', 'Payment', 1, '1000'),
            $this->makeSplit(2, 'TXN-GC-001', '5000', 'Office Expense', 100.0, 'C', 'Supplies', 0, null), // unmapped
        ];

        $request = $this->makeRequest('APPROVED', false, $splits);

        $splitRepository = $this->createMock(IGcSplitRepository::class);
        $splitRepository->expects($this->once())
            ->method('findSplitsByTransactionCode')
            ->with('TXN-GC-001')
            ->willReturn($splits);

        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $duplicateRepository->expects($this->never())->method('auditDecision');

        $db = $this->createMock(DbConnectionInterface::class);
        $db->expects($this->never())->method('executeUpdate');

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('warning');

        $service = new GcJournalPostingService($splitRepository, $duplicateRepository, $db, $logger);

        $result = $service->postGcJournal($request);

        $this->assertTrue($result->hasUnmapped());
        $this->assertSame(GcJournalPostingResultDTO::STATUS_UNMAPPED, $result->status);
        $this->assertSame([2], $result->unmappedSplitIds);
        $this->assertSame(0, $result->jeLineCount);
    }

    public function testNoSplitsReturnsError(): void
    {
        $request = $this->makeRequest('APPROVED', false, []);

        $splitRepository = $this->createMock(IGcSplitRepository::class);
        $splitRepository->expects($this->once())
            ->method('findSplitsByTransactionCode')
            ->with('TXN-GC-001')
            ->willReturn([]);

        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $duplicateRepository->expects($this->never())->method('auditDecision');

        $db = $this->createMock(DbConnectionInterface::class);
        $db->expects($this->never())->method('executeUpdate');

        $logger = $this->createMock(LoggerInterface::class);

        $service = new GcJournalPostingService($splitRepository, $duplicateRepository, $db, $logger);

        $result = $service->postGcJournal($request);

        $this->assertTrue($result->isFailed());
        $this->assertSame(GcJournalPostingResultDTO::STATUS_ERROR, $result->status);
    }

    public function testNotApprovedThrowsPostingException(): void
    {
        $splits = [
            $this->makeSplit(1, 'TXN-GC-001', '1000', 'My Checking', 100.0, 'D', 'Payment', 1, '1000'),
        ];

        $request = $this->makeRequest('PENDING', false, $splits);

        $splitRepository = $this->createMock(IGcSplitRepository::class);
        $splitRepository->expects($this->never())->method('findSplitsByTransactionCode');

        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $duplicateRepository->expects($this->never())->method('auditDecision');

        $db = $this->createMock(DbConnectionInterface::class);
        $db->expects($this->never())->method('executeUpdate');

        $logger = $this->createMock(LoggerInterface::class);

        $service = new GcJournalPostingService($splitRepository, $duplicateRepository, $db, $logger);

        $result = $service->postGcJournal($request);

        $this->assertTrue($result->isFailed());
        $this->assertSame(GcJournalPostingResultDTO::STATUS_ERROR, $result->status);
    }

    public function testPostBatchReturnsResultsForEachRequest(): void
    {
        $splits = [
            $this->makeSplit(1, 'TXN-GC-001', '1000', 'My Checking', 100.0, 'D', 'Payment', 1, '1000'),
            $this->makeSplit(2, 'TXN-GC-001', '5000', 'Office Expense', 100.0, 'C', 'Supplies', 0, '5000'),
        ];

        $request1 = $this->makeRequest('APPROVED', false, $splits);
        $request2 = $this->makeRequest('APPROVED', false, $splits);

        $splitRepository = $this->createMock(IGcSplitRepository::class);
        $splitRepository->expects($this->exactly(2))
            ->method('findSplitsByTransactionCode')
            ->willReturn($splits);

        $duplicateRepository = $this->createMock(IDuplicateTransactionRepository::class);
        $duplicateRepository->expects($this->exactly(2))->method('auditDecision');

        $db = $this->createMock(DbConnectionInterface::class);
        $db->expects($this->exactly(2))->method('executeUpdate');
        $db->expects($this->exactly(2))->method('lastInsertId')->willReturn(123);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->atLeastOnce())->method('info');

        $service = new GcJournalPostingService($splitRepository, $duplicateRepository, $db, $logger);

        $results = $service->postBatch([$request1, $request2]);

        $this->assertSame(2, count($results));
        $this->assertTrue($results[0]->isSuccessful());
        $this->assertTrue($results[1]->isSuccessful());
    }

    public function testGcSplitRowIsMappedAndNotMapped(): void
    {
        $mapped = $this->makeSplit(1, 'TXN', '1000', 'Checking', 100.0, 'D', null, 1, '1000');
        $unmapped = $this->makeSplit(2, 'TXN', '5000', 'Expense', 100.0, 'C', null, 0, null);

        $this->assertTrue($mapped->isMapped());
        $this->assertFalse($unmapped->isMapped());
    }

    public function testIsGstSplitDetectsGstByAccountName(): void
    {
        $service = $this->getServiceWithMocks();

        $reflection = new \ReflectionClass($service);
        $method = $reflection->getMethod('isGstSplit');
        $method->setAccessible(true);

        $gstSplit = $this->makeSplit(1, 'TXN', '2000', 'GST Collected', 7.0, 'C', 'GST', 0, '2000');
        $taxSplit = $this->makeSplit(2, 'TXN', '2000', 'Sales Tax Payable', 5.0, 'C', 'Tax', 0, '2000');
        $expenseSplit = $this->makeSplit(3, 'TXN', '5000', 'Office Expense', 100.0, 'C', 'Supplies', 0, '5000');

        $this->assertTrue($method->invoke($service, $gstSplit));
        $this->assertTrue($method->invoke($service, $taxSplit));
        $this->assertFalse($method->invoke($service, $expenseSplit));
    }

    private function getServiceWithMocks(): GcJournalPostingService
    {
        return new GcJournalPostingService(
            $this->createMock(IGcSplitRepository::class),
            $this->createMock(IDuplicateTransactionRepository::class),
            $this->createMock(DbConnectionInterface::class),
            $this->createMock(LoggerInterface::class)
        );
    }
}
