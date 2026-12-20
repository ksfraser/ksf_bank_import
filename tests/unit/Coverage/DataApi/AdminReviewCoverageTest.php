<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

use Ksfraser\FaBankImport\Import\Controllers\AdminReviewController;
use Ksfraser\FaBankImport\Import\Controllers\IResponseHandler;
use Ksfraser\FaBankImport\Import\Exceptions\DuplicateReviewException;
use Ksfraser\FaBankImport\Import\Exceptions\EntityNotFoundException;
use Ksfraser\FaBankImport\Import\Services\Review\AdminReviewService;
use Ksfraser\FaBankImport\Import\Services\Review\DTOs\QueryFilters;
use Ksfraser\FaBankImport\Import\Services\Review\DTOs\ReviewDecisionRequest;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 4) . '/src/Ksfraser/FaBankImport/Import/Controllers/AdminReviewController.php';

/**
 * Null/error/response-path coverage for AdminReviewService + AdminReviewController.
 */
final class AdminReviewCoverageTest extends TestCase
{
    /** @var array<int, array{0: mixed, 1: mixed}> */
    private $responses = array();
    private $handler;

    protected function setUp(): void
    {
        $this->responses = array();
        $this->handler = new class($this->responses) implements IResponseHandler {
            /** @var array<int, array{0: mixed, 1: mixed}> */
            public $calls;
            public function __construct(array &$calls)
            {
                $this->calls = &$calls;
            }
            public function jsonResponse($data, $statusCode = 200)
            {
                $this->calls[] = array('json', $statusCode);
            }
            public function successResponse($message = 'Success', $data = null)
            {
                $this->calls[] = array('success', $message);
            }
            public function errorResponse($message, $statusCode = 400)
            {
                $this->calls[] = array('error', $statusCode, $message);
            }
        };
        $_POST = array();
        $_GET = array();
    }

    private function pendingDuplicate(int $id = 42, string $status = 'PENDING'): DuplicateTransaction
    {
        return DuplicateTransaction::fromDatabaseRow(array(
            'duplicate_id' => $id,
            'transaction_code' => 'TX-' . $id,
            'trans_date' => '2026-01-01 10:00:00',
            'amount' => '10.00',
            'counterparty_name' => 'Acme',
            'bank_account_id' => 1,
            'confidence_score' => '0.8',
            'decision_status' => $status,
            'created_at' => '2026-01-01 10:00:00',
            'updated_at' => '2026-01-01 10:00:00',
        ));
    }

    private function service($repo, $review, $logger = null): AdminReviewService
    {
        return new AdminReviewService(
            $repo,
            $review,
            $logger ?: new class {
                public function info($message, array $context = array())
                {
                }
            }
        );
    }

    public function testGetDetailsNullThrowsNotFound(): void
    {
        $repo = new class {
            public function findById($id)
            {
                return null;
            }
        };
        $service = $this->service($repo, new \stdClass());

        $this->expectException(EntityNotFoundException::class);
        $service->getDuplicateDetails(9);
    }

    public function testRecordDecisionNullThrowsNotFound(): void
    {
        $repo = new class {
            public function findById($id)
            {
                return null;
            }
        };
        $service = $this->service($repo, new \stdClass());

        $this->expectException(EntityNotFoundException::class);
        $service->recordReviewDecision(new ReviewDecisionRequest(9, 'APPROVED'), 'alice');
    }

    public function testRecordDecisionRepositoryExceptionBecomesNotFound(): void
    {
        $repo = new class {
            public function findById($id)
            {
                throw new \RuntimeException('db');
            }
        };
        $service = $this->service($repo, new \stdClass());

        $this->expectException(EntityNotFoundException::class);
        $service->recordReviewDecision(new ReviewDecisionRequest(9, 'APPROVED'), 'alice');
    }

    public function testRecordDecisionNonPendingThrows(): void
    {
        $repo = new class {
            public function findById($id)
            {
                return \Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction::fromDatabaseRow(array(
                    'duplicate_id' => 1, 'transaction_code' => 'T', 'trans_date' => '2026-01-01 00:00:00',
                    'amount' => '1.00', 'counterparty_name' => 'A', 'bank_account_id' => 1,
                    'confidence_score' => '0.5', 'decision_status' => 'APPROVED',
                    'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00',
                ));
            }
        };
        $service = $this->service($repo, new \stdClass());

        $this->expectException(DuplicateReviewException::class);
        $service->recordReviewDecision(new ReviewDecisionRequest(1, 'APPROVED'), 'alice');
    }

    public function testRecordDecisionRoutesAllDecisions(): void
    {
        $duplicate = $this->pendingDuplicate();
        $repo = new class($duplicate) {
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
        $review = new class {
            /** @var string[] */
            public $calls = array();
            public function approve($duplicate, $by, $reason)
            {
                $this->calls[] = array('APPROVED', $duplicate->getDuplicateId());
            }
            public function reject($duplicate, $by, $reason)
            {
                $this->calls[] = array('REJECTED', $duplicate->getDuplicateId());
            }
            public function investigate($duplicate, $by, $reason)
            {
                $this->calls[] = array('INVESTIGATE', $duplicate->getDuplicateId());
            }
        };
        $service = $this->service($repo, $review);

        $service->recordReviewDecision(new ReviewDecisionRequest(42, 'APPROVED', 'ok'), 'alice');
        $service->recordReviewDecision(new ReviewDecisionRequest(42, 'REJECTED', 'ok'), 'alice');
        $service->recordReviewDecision(new ReviewDecisionRequest(42, 'INVESTIGATE'), 'alice');

        $this->assertSame(array('APPROVED', 'REJECTED', 'INVESTIGATE'), array_column($review->calls, 0));
    }

    public function testListDuplicatesInvalidFilterReturns400(): void
    {
        $_GET = array('status' => 'BOGUS');
        $controller = new AdminReviewController($this->service(new \stdClass(), new \stdClass()), $this->handler);

        $controller->listDuplicates();

        $this->assertSame('error', $this->responses[0][0]);
        $this->assertSame(400, $this->responses[0][1]);
    }

    public function testListDuplicatesFailureReturns500(): void
    {
        $_GET = array();
        $admin = new class {
            public function queryPendingDuplicates($filters)
            {
                throw new \RuntimeException('boom');
            }
        };
        $controller = new AdminReviewController($admin, $this->handler);

        $controller->listDuplicates();

        $this->assertSame('error', $this->responses[0][0]);
        $this->assertSame(500, $this->responses[0][1]);
    }

    public function testGetDuplicateNotFoundAndGeneric(): void
    {
        $admin = new class {
            public function getDuplicateDetails($id)
            {
                throw EntityNotFoundException::transactionNotFound($id);
            }
        };
        $controller = new AdminReviewController($admin, $this->handler);
        $controller->getDuplicate(1);
        $this->assertSame(404, $this->responses[0][1]);

        $admin2 = new class {
            public function getDuplicateDetails($id)
            {
                throw new \RuntimeException('boom');
            }
        };
        $controller2 = new AdminReviewController($admin2, $this->handler);
        $controller2->getDuplicate(1);
        $this->assertSame(500, $this->responses[1][1]);
    }

    public function testRecordDecisionSuccess(): void
    {
        $_POST = array('duplicate_id' => 42, 'decision' => 'APPROVED', 'reason' => 'ok');
        $admin = new class {
            public function recordReviewDecision($request, $by)
            {
            }
        };
        $controller = new AdminReviewController($admin, $this->handler);

        $controller->recordDecision();

        $this->assertSame('success', $this->responses[0][0]);
    }

    public function testRecordDecisionMissingFieldsReturns400(): void
    {
        $_POST = array();
        $controller = new AdminReviewController(new \stdClass(), $this->handler);

        $controller->recordDecision();

        $this->assertSame(400, $this->responses[0][1]);
    }

    public function testRecordDecisionDuplicateReviewExceptionReturns422(): void
    {
        $_POST = array('duplicate_id' => 42, 'decision' => 'APPROVED');
        $admin = new class {
            public function recordReviewDecision($request, $by)
            {
                throw new DuplicateReviewException('not pending');
            }
        };
        $controller = new AdminReviewController($admin, $this->handler);

        $controller->recordDecision();

        $this->assertSame(422, $this->responses[0][1]);
    }

    public function testRecordDecisionGenericExceptionReturns500(): void
    {
        $_POST = array('duplicate_id' => 42, 'decision' => 'APPROVED');
        $admin = new class {
            public function recordReviewDecision($request, $by)
            {
                throw new \RuntimeException('boom');
            }
        };
        $controller = new AdminReviewController($admin, $this->handler);

        $controller->recordDecision();

        $this->assertSame(500, $this->responses[0][1]);
    }
}
