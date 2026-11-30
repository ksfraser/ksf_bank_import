<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

use Ksfraser\FaBankImport\Import\Exceptions\DuplicateReviewException;
use Ksfraser\FaBankImport\Import\Services\Archive\ArchiveService;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ArchiveServiceCoverageTest extends TestCase
{
    private function duplicate(string $status): DuplicateTransaction
    {
        return DuplicateTransaction::fromDatabaseRow(array(
            'duplicate_id' => 5,
            'transaction_code' => 'TX-5',
            'trans_date' => '2026-01-01 00:00:00',
            'amount' => '1.00',
            'counterparty_name' => 'A',
            'bank_account_id' => 1,
            'confidence_score' => '0.5',
            'decision_status' => $status,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-01 00:00:00',
        ));
    }

    private function service($archiveRepo, LoggerInterface $logger): ArchiveService
    {
        $duplicateRepo = new class($this->duplicate('INVESTIGATE')) {
            private $d;
            public function __construct($d)
            {
                $this->d = $d;
            }
            public function findById($id)
            {
                return $this->d;
            }
        };

        return new ArchiveService($duplicateRepo, $archiveRepo, $logger);
    }

    public function testArchiveForInvestigationWrapsRepositoryFailure(): void
    {
        $archiveRepo = new class {
            public function archive($id, $status, $notes, $by)
            {
                throw new \RuntimeException('archive table locked');
            }
        };
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $this->expectException(DuplicateReviewException::class);
        $this->expectExceptionMessage('archive table locked');

        $this->service($archiveRepo, $logger)->archiveForInvestigation(5, 'notes', 'alice');
    }

    public function testArchiveForInvestigationSuccess(): void
    {
        $archiveRepo = new class {
            /** @var array<int, array<int, mixed>> */
            public $calls = array();
            public function archive($id, $status, $notes, $by)
            {
                $this->calls[] = array($id, $status, $notes, $by);
            }
        };
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('info');

        $this->service($archiveRepo, $logger)->archiveForInvestigation(5, 'notes', 'alice');

        $this->assertSame(array(array(5, 'INVESTIGATE', 'notes', 'alice')), $archiveRepo->calls);
    }
}
