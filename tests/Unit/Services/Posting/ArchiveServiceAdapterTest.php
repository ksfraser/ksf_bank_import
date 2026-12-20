<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Services\Posting;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Import\Services\Archive\ArchiveService;
use Ksfraser\FaBankImport\Import\Services\Posting\ArchiveServiceAdapter;

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class ArchiveServiceAdapterTest extends TestCase
{
    public function testRejectedReasonMapsToArchiveRejected(): void
    {
        $archiveService = $this->createMock(ArchiveService::class);
        $archiveService->expects($this->once())
            ->method('archiveRejected')
            ->with(1, 'Duplicate of TXN001', 'system');

        $adapter = new ArchiveServiceAdapter($archiveService);

        $this->assertTrue($adapter->archive(1, 'rejected', 'Duplicate of TXN001'));
    }

    public function testInvestigateReasonMapsToArchiveForInvestigation(): void
    {
        $archiveService = $this->createMock(ArchiveService::class);
        $archiveService->expects($this->once())
            ->method('archiveForInvestigation')
            ->with(2, 'Needs supervisor review', 'curator@example.com');

        $adapter = new ArchiveServiceAdapter($archiveService, 'curator@example.com');

        $this->assertTrue($adapter->archive(2, ' investigate ', 'Needs supervisor review'));
    }

    public function testUnsupportedReasonIsRejected(): void
    {
        $archiveService = $this->createMock(ArchiveService::class);
        $archiveService->expects($this->never())->method('archiveRejected');
        $archiveService->expects($this->never())->method('archiveForInvestigation');

        $adapter = new ArchiveServiceAdapter($archiveService);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported archive reason: PENDING');

        $adapter->archive(3, 'PENDING', '');
    }
}
