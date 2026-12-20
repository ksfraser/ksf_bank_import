<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

use Ksfraser\FaBankImport\Import\Exceptions\InvalidReasonException;
use Ksfraser\FaBankImport\Import\Exceptions\InvalidWorkflowTransitionException;
use Ksfraser\FaBankImport\Import\Exceptions\RepositoryException;
use Ksfraser\FaBankImport\Import\Services\Review\DuplicateReviewService;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Import\Services\Review\Interfaces\IEventPublisher;
use Ksfraser\FaBankImport\Import\Services\Review\Interfaces\ILogger;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;
use PHPUnit\Framework\TestCase;

/**
 * Rate-limit / error-path coverage for DuplicateReviewService.
 */
final class DuplicateReviewServiceCoverageTest extends TestCase
{
    /** @var \PHPUnit\Framework\MockObject\MockObject&IDuplicateTransactionRepository */
    private $repository;
    /** @var \PHPUnit\Framework\MockObject\MockObject&IEventPublisher */
    private $publisher;
    /** @var \PHPUnit\Framework\MockObject\MockObject&ILogger */
    private $logger;
    private DuplicateReviewService $service;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(IDuplicateTransactionRepository::class);
        $this->publisher = $this->createMock(IEventPublisher::class);
        $this->logger = $this->createMock(ILogger::class);
        $this->service = new DuplicateReviewService($this->repository, $this->publisher, $this->logger);
    }

    private function pendingTransaction(string $status = 'PENDING'): DuplicateTransaction
    {
        return DuplicateTransaction::fromDatabaseRow(array(
            'duplicate_id' => 21,
            'transaction_code' => 'TX-1',
            'trans_date' => '2026-01-01 10:00:00',
            'amount' => '25.00',
            'counterparty_name' => 'Acme',
            'bank_account_id' => 3,
            'confidence_score' => '0.9',
            'decision_status' => $status,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ));
    }

    public function testRejectNonPendingThrowsInvalidTransition(): void
    {
        $this->expectException(InvalidWorkflowTransitionException::class);
        $this->service->reject($this->pendingTransaction('APPROVED'), 'alice', 'reason');
    }

    public function testInvestigateNonPendingThrowsInvalidTransition(): void
    {
        $this->expectException(InvalidWorkflowTransitionException::class);
        $this->service->investigate($this->pendingTransaction('REJECTED'), 'alice');
    }

    public function testRejectEmptyReasonThrows(): void
    {
        $this->expectException(InvalidReasonException::class);
        $this->service->reject($this->pendingTransaction(), 'alice', '   ');
    }

    public function testRejectRepositoryFailureWrapped(): void
    {
        $this->repository->method('update')->willThrowException(new \RuntimeException('db down'));
        $this->logger->expects($this->once())->method('error');

        $this->expectException(RepositoryException::class);
        $this->service->reject($this->pendingTransaction(), 'alice', 'duplicate');
    }

    public function testInvestigateRepositoryFailureWrapped(): void
    {
        $this->repository->method('update')->willThrowException(new \RuntimeException('db down'));
        $this->logger->expects($this->once())->method('error');

        $this->expectException(RepositoryException::class);
        $this->service->investigate($this->pendingTransaction(), 'alice', 'look closer');
    }

    public function testApproveRepositoryFailureWrapped(): void
    {
        $this->repository->method('update')->willThrowException(new \RuntimeException('db down'));
        $this->logger->expects($this->once())->method('error');

        $this->expectException(RepositoryException::class);
        $this->service->approve($this->pendingTransaction(), 'alice', 'ok');
    }

    public function testOversizedReasonRejected(): void
    {
        $this->expectException(InvalidReasonException::class);
        $this->service->approve($this->pendingTransaction(), 'alice', str_repeat('x', 501));
    }

    public function testEventPublishFailureDoesNotFailDecision(): void
    {
        $this->publisher->method('publish')->willThrowException(new \RuntimeException('bus down'));
        $this->logger->expects($this->once())->method('error');

        $decision = $this->service->approve($this->pendingTransaction(), 'alice', 'ok');

        $this->assertSame('APPROVED', $decision->decisionStatus);
    }

    public function testSanitizeStripsNullBytesAndEscapes(): void
    {
        $decision = $this->service->approve($this->pendingTransaction(), 'alice', "  <b>x</b>\0  ");

        $this->assertSame('&lt;b&gt;x&lt;/b&gt;', $decision->reason);
    }

    public function testInvestigateWithoutNotes(): void
    {
        $decision = $this->service->investigate($this->pendingTransaction(), 'alice');

        $this->assertSame('INVESTIGATE', $decision->decisionStatus);
        $this->assertNull($decision->notes);
    }

    public function testValidateWorkflowTransitionViaReflection(): void
    {
        $method = new \ReflectionMethod(DuplicateReviewService::class, 'validateWorkflowTransition');
        $method->setAccessible(true);

        $method->invoke($this->service, 'PENDING', 'APPROVED');
        $this->assertTrue(true);

        try {
            $method->invoke($this->service, 'UNKNOWN', 'APPROVED');
            $this->fail('Expected invalid status to throw');
        } catch (InvalidWorkflowTransitionException $e) {
            $this->assertInstanceOf(InvalidWorkflowTransitionException::class, $e);
        }

        try {
            $method->invoke($this->service, 'PENDING', 'BOGUS');
            $this->fail('Expected invalid decision to throw');
        } catch (InvalidWorkflowTransitionException $e) {
            $this->assertInstanceOf(InvalidWorkflowTransitionException::class, $e);
        }
    }
}
