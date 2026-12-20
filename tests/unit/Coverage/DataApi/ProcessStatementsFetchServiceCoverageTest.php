<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

require_once __DIR__ . '/Support/TransactionFetchExceptionStub.php';
require_once __DIR__ . '/Support/fetch_fa_stubs.php';

use Ksfraser\FaBankImport\Import\Exceptions\TransactionFetchException;
use Ksfraser\FaBankImport\Import\Services\FetchDbState;
use Ksfraser\FaBankImport\Import\Services\ProcessStatementsFetchService;
use Ksfraser\FaBankImport\Import\Services\StatementFetchQuery;
use PHPUnit\Framework\TestCase;

/**
 * Coverage for the statement fetch query value object and fetch service.
 *
 * @BABOK FR-PROC-001 | BR-PROC-001 | UAT-PROC-001
 */
class ProcessStatementsFetchServiceCoverageTest extends TestCase
{
    public function testStatementFetchQueryDefaults(): void
    {
        $query = StatementFetchQuery::fromPost(null, array());

        $this->assertNull($query->statusFilter);
        $this->assertNull($query->dateFrom);
        $this->assertNull($query->dateTo);
        $this->assertSame(100, $query->limit);
        $this->assertSame(array(), $query->filters);
    }

    public function testStatementFetchQueryFromPostFull(): void
    {
        $query = StatementFetchQuery::fromPost(
            3,
            array('limit' => '250', 'date_from' => '2026-01-01', 'date_to' => '2026-02-01 12:30:00'),
            array('status' => 'ok')
        );

        $this->assertSame(3, $query->statusFilter);
        $this->assertSame('2026-01-01', $query->dateFrom);
        $this->assertSame('2026-02-01', $query->dateTo);
        $this->assertSame(250, $query->limit);
        $this->assertSame(array('status' => 'ok'), $query->filters);
    }

    public function testStatementFetchQueryEmptyDatesBecomeNull(): void
    {
        $query = StatementFetchQuery::fromPost(null, array('date_from' => '', 'date_to' => null));
        $this->assertNull($query->dateFrom);
        $this->assertNull($query->dateTo);
    }

    /**
     * @dataProvider invalidQueryProvider
     */
    public function testStatementFetchQueryRejectsInvalid(array $post): void
    {
        $this->expectException(\InvalidArgumentException::class);
        StatementFetchQuery::fromPost(null, $post);
    }

    public function invalidQueryProvider(): array
    {
        return array(
            'limit zero' => array(array('limit' => 0)),
            'limit negative' => array(array('limit' => -5)),
            'limit too high' => array(array('limit' => 1001)),
            'bad date' => array(array('date_from' => 'not-a-date')),
            'reversed range' => array(array('date_from' => '2026-02-01', 'date_to' => '2026-01-01')),
        );
    }

    public function testFetchDelegatesToProvider(): void
    {
        $provider = new class {
            public $calls = array();

            public function fetch($status, $filters, $dateFrom, $dateTo, $limit)
            {
                $this->calls[] = array($status, $filters, $dateFrom, $dateTo, $limit);
                return array('row');
            }

            public function fetchWithTransactions($id)
            {
                return array('id' => $id);
            }

            public function count($status)
            {
                return 12;
            }
        };

        $service = new ProcessStatementsFetchService($provider);
        $result = $service->fetch(1, array('status' => 'ok', 'junk' => 'x'), array('limit' => 10, 'date_from' => '2026-01-01'));

        $this->assertSame(array('row'), $result);
        $this->assertSame(1, $provider->calls[0][0]);
        $this->assertSame(array('status' => 'ok'), $provider->calls[0][1]);
        $this->assertSame('2026-01-01', $provider->calls[0][2]);
        $this->assertNull($provider->calls[0][3]);
        $this->assertSame(10, $provider->calls[0][4]);
    }

    public function testFetchWrapsProviderErrors(): void
    {
        $provider = new class {
            public function fetch($status, $filters, $dateFrom, $dateTo, $limit)
            {
                throw new \RuntimeException('boom');
            }
        };

        $service = new ProcessStatementsFetchService($provider);

        $this->expectException(TransactionFetchException::class);
        $service->fetch();
    }

    public function testFetchDirectFallbackReturnsRows(): void
    {
        $service = new ProcessStatementsFetchService();
        $result = $service->fetch(3, array('bank' => 'TD', 'currency' => 'CAD'), array(
            'limit' => 50,
            'date_from' => '2026-01-01',
            'date_to' => '2026-12-31',
        ));

        $this->assertSame(array(), $result);
    }

    public function testFetchDirectFallbackReturnsDatabaseRows(): void
    {
        FetchDbState::reset();
        FetchDbState::$statementRows = array(array('id' => 1, 'status' => 3));

        $service = new ProcessStatementsFetchService();
        $this->assertSame(array(array('id' => 1, 'status' => 3)), $service->fetch(3));
    }

    public function testFetchWithTransactionsDirectFallbackReturnsStatementAndRows(): void
    {
        FetchDbState::reset();
        FetchDbState::$statementRows = array(array('id' => 9, 'status' => 0));
        FetchDbState::$transactionRows = array(array('id' => 11), array('id' => 12));

        $service = new ProcessStatementsFetchService();
        $result = $service->fetchWithTransactions(9);

        $this->assertSame(9, $result['id']);
        $this->assertSame(array(array('id' => 11), array('id' => 12)), $result['transactions']);
    }

    public function testFetchWithTransactionsDelegates(): void
    {
        $provider = new class {
            public function fetchWithTransactions($id)
            {
                return array('id' => $id, 'transactions' => array());
            }
        };

        $service = new ProcessStatementsFetchService($provider);
        $this->assertSame(array('id' => 5, 'transactions' => array()), $service->fetchWithTransactions(5));
    }

    public function testFetchWithTransactionsNotFound(): void
    {
        $service = new ProcessStatementsFetchService();

        $this->expectException(TransactionFetchException::class);
        $service->fetchWithTransactions(0);
    }

    public function testFetchWithTransactionsWrapsErrors(): void
    {
        $provider = new class {
            public function fetchWithTransactions($id)
            {
                throw new \RuntimeException('boom');
            }
        };

        $service = new ProcessStatementsFetchService($provider);

        $this->expectException(TransactionFetchException::class);
        $service->fetchWithTransactions(7);
    }

    public function testFetchWithTransactionsDirectFallback(): void
    {
        // The FA db_* stubs return no statement row, so the direct fallback
        // reports not-found. (The statement+transactions branch is unreachable
        // under the current global db_query/db_fetch_assoc stubs.)
        $service = new ProcessStatementsFetchService();

        $this->expectException(TransactionFetchException::class);
        $service->fetchWithTransactions(9);
    }

    public function testFetchUnprocessedClampsLimit(): void
    {
        $provider = new class {
            public $limit = null;

            public function fetch($status, $filters, $dateFrom, $dateTo, $limit)
            {
                $this->limit = $limit;
                return array();
            }
        };

        $service = new ProcessStatementsFetchService($provider);
        $service->fetchUnprocessed(500);
        $this->assertSame(500, $provider->limit);

        $service->fetchUnprocessed(0);
        $this->assertSame(100, $provider->limit);
    }

    public function testCountUsesProviderThenDirect(): void
    {
        $provider = new class {
            public function count($status)
            {
                return 42;
            }
        };
        $this->assertSame(42, (new ProcessStatementsFetchService($provider))->count(1));

        $this->assertSame(0, (new ProcessStatementsFetchService())->count(2));
        $this->assertSame(0, (new ProcessStatementsFetchService())->count());
    }

    public function testCountSwallowsErrors(): void
    {
        $provider = new class {
            public function count($status)
            {
                throw new \RuntimeException('boom');
            }
        };
        $this->assertSame(0, (new ProcessStatementsFetchService($provider))->count());
    }

    public function testStatementFetchQueryEmptyDateIsInvalidViaReflection(): void
    {
        $method = new \ReflectionMethod(StatementFetchQuery::class, 'isValidDate');
        $method->setAccessible(true);
        $this->assertFalse($method->invoke(null, ''));
        $this->assertTrue($method->invoke(null, '2026-01-01'));
    }

    public function testWhitelistedFilterAndDateHelpers(): void
    {
        $service = new class extends ProcessStatementsFetchService {
            public function exposeWhitelist(array $filters): array
            {
                return $this->getWhitelistedFilters($filters);
            }

            public function exposeIsValidDate(string $date): bool
            {
                return $this->isValidDate($date);
            }

            public function exposeLimit($limit): int
            {
                return $this->validateLimit($limit);
            }
        };

        $this->assertSame(
            array('status' => 'a', 'account' => 'b'),
            $service->exposeWhitelist(array(
                'status' => 'a',
                'bank' => '',
                'account' => 'b',
                'currency' => null,
                'other' => 'ignored',
            ))
        );
        $this->assertTrue($service->exposeIsValidDate('2026-01-01'));
        $this->assertFalse($service->exposeIsValidDate('2026-13-01'));
        $this->assertSame(7, $service->exposeLimit('7'));
        $this->assertSame(100, $service->exposeLimit('0'));
        $this->assertSame(100, $service->exposeLimit('2000'));
    }
}
