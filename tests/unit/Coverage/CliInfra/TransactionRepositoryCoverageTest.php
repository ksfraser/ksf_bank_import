<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra;

use Ksfraser\FaBankImport\Database\TransactionQueryBuilder;
use Ksfraser\FaBankImport\Repositories\RepositoryDbStub;
use Ksfraser\FaBankImport\Repositories\TransactionRepository;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Screens/Repositories/fa_repository_db_stubs.php';

class TransactionRepositoryCoverageTest extends TestCase
{
    /** @var TransactionRepository */
    private $repository;

    protected function setUp(): void
    {
        RepositoryDbStub::reset();
        RepositoryDbStub::$active = true;
        $this->repository = new TransactionRepository(new TransactionQueryBuilder());
    }

    protected function tearDown(): void
    {
        RepositoryDbStub::reset();
        RepositoryDbStub::$active = false;
    }

    public function testUpdateRejectsInvalidInput(): void
    {
        $this->assertFalse($this->repository->update(0, ['status' => 1]));
        $this->assertFalse($this->repository->update(-1, ['status' => 1]));
        $this->assertFalse($this->repository->update(1, []));
        $this->assertSame([], RepositoryDbStub::$queries);
    }

    public function testUpdateWritesColumnsAndReportsAffectedRows(): void
    {
        RepositoryDbStub::$affected = 2;

        $this->assertTrue($this->repository->update(5, [
            'status' => 1,
            'matched' => true,
            'transactionTitle' => "O'Brien",
        ]));

        $sql = RepositoryDbStub::$queries[0];
        $this->assertStringContainsString('UPDATE 0_bi_transactions SET status = 1, matched = 1, transactionTitle = \'O\\\'Brien\' WHERE g_id = 5', $sql);
    }

    public function testUpdateReturnsFalseWhenNoRowsAreAffected(): void
    {
        RepositoryDbStub::$affected = 0;

        $this->assertFalse($this->repository->update(5, ['status' => 0]));
    }

    public function testFindByStatusDelegatesToTheFilterQuery(): void
    {
        RepositoryDbStub::queue([
            ['id' => 1, 'status' => 'matched'],
        ]);

        $this->assertSame([['id' => 1, 'status' => 'matched']], $this->repository->findByStatus('matched'));
        $this->assertStringContainsString('t.status =', RepositoryDbStub::$queries[0]);
    }

    public function testSaveRejectsEmptyInput(): void
    {
        $this->assertFalse($this->repository->save([]));
        $this->assertSame([], RepositoryDbStub::$queries);
    }

    public function testSaveInsertsColumnsAndReportsAffectedRows(): void
    {
        RepositoryDbStub::$affected = 1;

        $this->assertTrue($this->repository->save([
            'id' => 1,
            'status' => 1,
            'transactionTitle' => "O'Brien",
        ]));

        $sql = RepositoryDbStub::$queries[0];
        $this->assertStringContainsString('INSERT INTO 0_bi_transactions (id, status, transactionTitle)', $sql);
        $this->assertStringContainsString("VALUES (1, 1, 'O\\'Brien')", $sql);
    }

    public function testSaveReturnsFalseWhenNoRowsAreAffected(): void
    {
        RepositoryDbStub::$affected = 0;

        $this->assertFalse($this->repository->save(['status' => 1]));
    }

    public function testFindAllAndFindByIdAndFilters(): void
    {
        RepositoryDbStub::queue([
            ['id' => 1, 'status' => 0],
            ['id' => 2, 'status' => 1],
        ]);

        $this->assertCount(2, $this->repository->findAll());
        $this->assertStringContainsString('FROM 0_bi_transactions t', RepositoryDbStub::$queries[0]);

        RepositoryDbStub::queue([['id' => 42, 'status' => 1]]);
        $this->assertSame(['id' => 42, 'status' => 1], $this->repository->findById(42));
        $this->assertNull($this->repository->findById(43));

        RepositoryDbStub::queue([['id' => 1]]);
        $this->assertSame([['id' => 1]], $this->repository->findByFilters([
            'dateFrom' => '2025-01-01',
            'dateTo' => '2025-12-31',
            'status' => 1,
            'limit' => 10,
        ]));
        $sql = RepositoryDbStub::$queries[3];
        $this->assertStringContainsString('LIMIT 10', $sql);
    }

    public function testUpdateTransactionsResetPrevoidAndNormalPairing(): void
    {
        RepositoryDbStub::$affected = 3;

        $this->assertSame(3, $this->repository->updateTransactions([4, 5], 1, 100, 12, true, false, 'SP', '17'));
        $sql = RepositoryDbStub::$queries[0];
        $this->assertStringContainsString('SET status = 1', $sql);
        $this->assertStringContainsString('WHERE id IN (4,5)', $sql);

        $this->assertSame(3, $this->repository->reset([8, 9], 55, 12));
        $this->assertStringContainsString('SET status = 0', RepositoryDbStub::$queries[1]);

        $this->assertSame(3, $this->repository->prevoid(77, 12));
        $this->assertStringContainsString('WHERE fa_trans_no = 77', RepositoryDbStub::$queries[2]);

        RepositoryDbStub::queue([['count' => 3]]);
        $this->assertSame([['count' => 3]], $this->repository->findNormalPairing());
        RepositoryDbStub::queue([]);
        $this->assertSame([], $this->repository->findNormalPairing('ACC-1'));
        $this->assertStringContainsString("WHERE account = 'ACC-1'", RepositoryDbStub::$queries[4]);
    }
}
