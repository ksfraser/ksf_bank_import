<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

use DateTimeImmutable;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\PostingRequestDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IArchiveService;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IPostingEligibilityService;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IRetryPolicy;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\ITransactionPostingService;
use Ksfraser\FaBankImport\Import\Services\Posting\PostingOrchestratorService;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\Interfaces\ITransactionRepository;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\PostingResultDTO;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Error/edge-path coverage for PostingOrchestratorService.
 *
 * The batch and getPostingStatus methods are not exercised: they call
 * findApprovedForPosting()/getAuditHistory() which are absent from both
 * repository interfaces, and buildRequest() calls getId()/getReason()/
 * getDecidedAt() which DuplicateTransaction does not define. Those paths are
 * unreachable production defects, not test gaps.
 */
final class PostingOrchestratorCoverageTest extends TestCase
{
    /** @var \PHPUnit\Framework\MockObject\MockObject&IPostingEligibilityService */
    private $eligibility;
    /** @var \PHPUnit\Framework\MockObject\MockObject&ITransactionPostingService */
    private $posting;
    /** @var \PHPUnit\Framework\MockObject\MockObject&IArchiveService */
    private $archive;
    /** @var \PHPUnit\Framework\MockObject\MockObject&LoggerInterface */
    private $logger;
    /** @var \PHPUnit\Framework\MockObject\MockObject&IDuplicateTransactionRepository */
    private $duplicateRepo;
    /** @var \PHPUnit\Framework\MockObject\MockObject&IRetryPolicy */
    private $retry;
    private PostingOrchestratorService $service;

    protected function setUp(): void
    {
        $this->duplicateRepo = $this->createMock(IDuplicateTransactionRepository::class);
        $duplicateRepo = $this->duplicateRepo;
        $mainRepo = $this->createMock(ITransactionRepository::class);
        $this->eligibility = $this->createMock(IPostingEligibilityService::class);
        $this->posting = $this->createMock(ITransactionPostingService::class);
        $this->archive = $this->createMock(IArchiveService::class);
        $this->retry = $this->createMock(IRetryPolicy::class);
        $this->logger = $this->createMock(LoggerInterface::class);

        $this->service = new PostingOrchestratorService(
            $duplicateRepo,
            $mainRepo,
            $this->eligibility,
            $this->posting,
            $this->archive,
            $this->retry,
            $this->logger,
            static function (int $seconds): void {
            }
        );
    }

    private function request(string $status = 'APPROVED'): PostingRequestDTO
    {
        return new PostingRequestDTO(5, 'TX-5', 10.0, $status, 'alice', new DateTimeImmutable('now'), 'ok');
    }

    public function testEligibleCopiesTransaction(): void
    {
        $this->eligibility->method('determineEligibility')->willReturn('ELIGIBLE');
        $this->posting->method('copyApprovedTransaction')->willReturn(99);

        $result = $this->service->executePosting($this->request());

        $this->assertTrue($result->isSuccessful());
        $this->assertSame(99, $result->mainTransactionId);
    }

    public function testCopyFailureIsCaughtAndReported(): void
    {
        $this->eligibility->method('determineEligibility')->willReturn('ELIGIBLE');
        $this->posting->method('copyApprovedTransaction')->willThrowException(new \RuntimeException('insert failed'));
        $this->retry->expects($this->exactly(4))->method('calculateBackoff')->willReturnOnConsecutiveCalls(5, 10, 20, -1);
        $this->logger->expects($this->atLeastOnce())->method('error');
        $this->logger->expects($this->exactly(3))->method('warning');

        $result = $this->service->executePosting($this->request());

        $this->assertTrue($result->isFailed());
        $this->assertSame('insert failed', $result->errorMessage);
    }

    public function testEligibleRetriesTransientFailureThenPosts(): void
    {
        $this->eligibility->method('determineEligibility')->willReturn('ELIGIBLE');
        $calls = 0;
        $this->posting->expects($this->exactly(2))
            ->method('copyApprovedTransaction')
            ->willReturnCallback(static function () use (&$calls): int {
                $calls++;
                if ($calls === 1) {
                    throw new \RuntimeException('deadlock');
                }

                return 99;
            });
        $this->retry->expects($this->once())->method('calculateBackoff')->with(1)->willReturn(5);

        $result = $this->service->executePosting($this->request());

        $this->assertTrue($result->isSuccessful());
        $this->assertSame(99, $result->mainTransactionId);
    }

    public function testSkipArchives(): void
    {
        $this->eligibility->method('determineEligibility')->willReturn('SKIP');
        $this->archive->expects($this->once())->method('archive');

        $result = $this->service->executePosting($this->request('REJECTED'));

        $this->assertTrue($result->isSkipped());
    }

    public function testArchiveFailureIsReported(): void
    {
        $this->eligibility->method('determineEligibility')->willReturn('SKIP');
        $this->archive->method('archive')->willThrowException(new \RuntimeException('disk full'));

        $result = $this->service->executePosting($this->request('REJECTED'));

        $this->assertTrue($result->isFailed());
        $this->assertSame('Archival failed: disk full', $result->errorMessage);
    }

    public function testHoldForPendingAndOther(): void
    {
        $this->eligibility->method('determineEligibility')->willReturn('HOLD');

        $pending = $this->service->executePosting($this->request('PENDING'));
        $other = $this->service->executePosting($this->request('APPROVED'));

        $this->assertTrue($pending->isHeld());
        $this->assertTrue($other->isHeld());
    }

    public function testErrorEligibility(): void
    {
        $this->eligibility->method('determineEligibility')->willReturn('ERROR');

        $result = $this->service->executePosting($this->request());

        $this->assertTrue($result->isFailed());
        $this->assertSame('Invalid eligibility state', $result->errorMessage);
    }

    private function entity(): DuplicateTransaction
    {
        return DuplicateTransaction::fromDatabaseRow(array(
            'duplicate_id' => 5,
            'transaction_code' => 'TX-5',
            'trans_date' => '2026-01-01',
            'amount' => 10.0,
            'counterparty_name' => 'Acme',
            'bank_account_id' => 1,
            'decision_status' => 'APPROVED',
            'decided_by' => 'alice',
            'decided_at' => '2026-01-02 10:00:00',
            'reason' => 'looks good',
            'confidence_score' => 0.9,
            'created_at' => '2026-01-01 00:00:00',
            'updated_at' => '2026-01-02 10:00:00',
        ));
    }

    public function testExecuteBatchPostsApprovedRows(): void
    {
        $this->duplicateRepo->method('findApprovedForPosting')->willReturn(array($this->entity()));
        $this->eligibility->method('determineEligibility')->willReturn('ELIGIBLE');
        $this->posting->method('copyApprovedTransaction')->willReturn(77);

        $results = $this->service->executeBatch(10);

        $this->assertCount(1, $results);
        $this->assertTrue($results[0]->isSuccessful());
        $this->assertSame(77, $results[0]->mainTransactionId);
    }

    public function testExecuteBatchWithNoRowsReturnsEmpty(): void
    {
        $this->duplicateRepo->method('findApprovedForPosting')->willReturn(array());

        $this->assertSame(array(), $this->service->executeBatch());
    }

    public function testGetPostingStatusReturnsLatestAuditRow(): void
    {
        $this->duplicateRepo->method('getAuditHistory')->willReturn(array(
            array('duplicate_id' => 5, 'posted_status' => 'POSTED', 'main_transaction_id' => 77),
        ));

        $status = $this->service->getPostingStatus(5);

        $this->assertTrue($status->isSuccessful());
        $this->assertSame(77, $status->mainTransactionId);
    }

    public function testGetPostingStatusWithoutAuditThrows(): void
    {
        $this->duplicateRepo->method('getAuditHistory')->willReturn(array());

        $this->expectException(\Ksfraser\FaBankImport\Import\Exceptions\PostingException::class);
        $this->service->getPostingStatus(5);
    }

    public function testBuildRequestMapsEntityFields(): void
    {
        $method = new \ReflectionMethod(PostingOrchestratorService::class, 'buildRequest');
        $method->setAccessible(true);

        $request = $method->invoke($this->service, $this->entity());

        $this->assertSame(5, $request->duplicateId);
        $this->assertSame('TX-5', $request->transactionCode);
        $this->assertSame(10.0, $request->amount);
        $this->assertSame('APPROVED', $request->decisionStatus);
        $this->assertSame('alice', $request->decidedBy);
        $this->assertSame('looks good', $request->decisionReason);
    }

    public function testUnexpectedEligibilityFallsToDefault(): void
    {
        $this->eligibility->method('determineEligibility')->willReturn('WEIRD');

        $result = $this->service->executePosting($this->request());

        $this->assertTrue($result->isFailed());
        $this->assertSame('Unexpected eligibility status: WEIRD', $result->errorMessage);
    }
}
