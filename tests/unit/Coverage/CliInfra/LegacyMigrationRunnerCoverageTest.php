<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra;

use Ksfraser\FaBankImport\Migrations\CreateBiTransactionsDupeTable;
use Ksfraser\FaBankImport\Migrations\MigrationRunner;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakeLegacyMigration;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakePdo;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakeStatement;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/FakePdo.php';

class LegacyMigrationRunnerCoverageTest extends TestCase
{
    public function testConstructorConfiguresPdo(): void
    {
        $pdo = new FakePdo();
        new MigrationRunner($pdo);

        $this->assertCount(1, $pdo->attributeCalls);
        $this->assertSame(\PDO::ATTR_ERRMODE, $pdo->attributeCalls[0][0]);
        $this->assertSame(\PDO::ERRMODE_EXCEPTION, $pdo->attributeCalls[0][1]);
    }

    public function testRegisterAndRegisterAll(): void
    {
        $pdo = new FakePdo();
        $runner = new MigrationRunner($pdo);
        $migration = new FakeLegacyMigration('v1');

        $this->assertSame($runner, $runner->register($migration));
        $this->assertSame(['v1'], $runner->getPendingMigrations());

        $runner->registerAll();
        $status = $runner->getStatus();
        $this->assertCount(2, $status);
        $this->assertSame('pending', strtolower($status[0]['status']));
        $this->assertSame('pending', strtolower($status[1]['status']));
    }

    public function testRunPendingExecutesOnlyUnappliedMigrations(): void
    {
        ob_start();
        $pdo = $this->makePdo([], 0, []);
        $runner = new MigrationRunner($pdo);
        $pending = new FakeLegacyMigration('v1');
        $applied = new FakeLegacyMigration('v2');
        $runner->register($pending)->register($applied);

        $pdo->queryHandler = function (string $sql) {
            $statement = new FakeStatement();
            if (strpos($sql, 'SELECT version FROM db_migrations ORDER BY executed_at') !== false) {
                $statement->rows = ['v2'];
            }

            return $statement;
        };

        $this->assertSame(['v1'], $runner->runPending());
        $this->assertSame(1, $pending->upCount);
        $this->assertSame(0, $applied->upCount);
        $this->assertStringContainsString('Executed: v1', $this->readOutput());
    }

    public function testRunPendingRethrowsMigrationFailure(): void
    {
        ob_start();
        $runner = new MigrationRunner($this->makePdo([], 0, []));
        $migration = new FakeLegacyMigration('v1');
        $migration->upError = new \RuntimeException('boom');
        $runner->register($migration);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('boom');

        try {
            $runner->runPending();
        } finally {
            $this->assertStringContainsString('Error executing v1', $this->readOutput());
        }
    }

    public function testRunHandlesUnknownAlreadyAppliedAndSuccess(): void
    {
        ob_start();
        $runner = new MigrationRunner($this->makePdo([], 0, []));
        $migration = new FakeLegacyMigration('v1');
        $runner->register($migration);

        try {
            $runner->run('missing');
            $this->fail('Expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Migration not found: missing', $e->getMessage());
        }

        $appliedPdo = $this->makePdo(['v1'], 0, []);
        $appliedRunner = new MigrationRunner($appliedPdo);
        $appliedRunner->register($migration);

        $this->assertTrue($appliedRunner->run('v1'));
        $this->assertSame(0, $migration->upCount);

        $successPdo = $this->makePdo([], 0, []);
        $successRunner = new MigrationRunner($successPdo);
        $successRunner->register($migration);

        $this->assertTrue($successRunner->run('v1'));
        $this->assertSame(1, $migration->upCount);
        $this->assertStringContainsString('Already applied: v1', $this->readOutput());
    }

    public function testRunRethrowsFailure(): void
    {
        ob_start();
        $runner = new MigrationRunner($this->makePdo([], 0, []));
        $migration = new FakeLegacyMigration('v1');
        $migration->upError = new \RuntimeException('up failed');
        $runner->register($migration);

        $this->expectException(\RuntimeException::class);

        try {
            $runner->run('v1');
        } finally {
            $this->assertStringContainsString('Failed: up failed', $this->readOutput());
        }
    }

    public function testRollbackBatchWithNoBatch(): void
    {
        ob_start();
        $runner = new MigrationRunner($this->makePdo([], 0, []));

        $this->assertSame([], $runner->rollbackBatch());
        $this->assertStringContainsString('No migrations to rollback', $this->readOutput());
    }

    public function testRollbackBatchRollsBackKnownMigrations(): void
    {
        ob_start();
        $runner = new MigrationRunner($this->makePdo(['v1'], 3, ['v1']));
        $migration = new FakeLegacyMigration('v1');
        $runner->register($migration);

        $this->assertSame(['v1'], $runner->rollbackBatch());
        $this->assertSame(1, $migration->downCount);
        $this->assertStringContainsString('Rolled back: v1', $this->readOutput());
    }

    public function testRollbackBatchSkipsUnknownMigrations(): void
    {
        $runner = new MigrationRunner($this->makePdo(['gone'], 3, ['gone']));

        $this->assertSame([], $runner->rollbackBatch());
    }

    public function testRollbackBatchRethrowsFailure(): void
    {
        ob_start();
        $runner = new MigrationRunner($this->makePdo(['v1'], 3, ['v1']));
        $migration = new FakeLegacyMigration('v1');
        $migration->downError = new \RuntimeException('down failed');
        $runner->register($migration);

        $this->expectException(\RuntimeException::class);

        try {
            $runner->rollbackBatch();
        } finally {
            $this->assertStringContainsString('Failed to rollback v1', $this->readOutput());
        }
    }

    public function testRollbackUnknownAndSuccess(): void
    {
        $runner = new MigrationRunner($this->makePdo([], 0, []));
        $migration = new FakeLegacyMigration('v1');
        $runner->register($migration);

        try {
            $runner->rollback('missing');
            $this->fail('Expected InvalidArgumentException');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Migration not found: missing', $e->getMessage());
        }

        ob_start();
        $this->assertTrue($runner->rollback('v1'));
        $this->assertSame(1, $migration->downCount);
        $this->assertStringContainsString('Rolled back: v1', $this->readOutput());
    }

    public function testRollbackRethrowsFailure(): void
    {
        ob_start();
        $runner = new MigrationRunner($this->makePdo([], 0, []));
        $migration = new FakeLegacyMigration('v1');
        $migration->downError = new \RuntimeException('rollback failed');
        $runner->register($migration);

        $this->expectException(\RuntimeException::class);

        try {
            $runner->rollback('v1');
        } finally {
            $this->assertStringContainsString('Failed: rollback failed', $this->readOutput());
        }
    }

    public function testGetAppliedMigrationsAndFailure(): void
    {
        $pdo = $this->makePdo(['v1', 'v2'], 0, []);
        $runner = new MigrationRunner($pdo);
        $this->assertSame(['v1', 'v2'], $runner->getAppliedMigrations());

        $pdo = $this->makePdo([], 0, []);
        $pdo->queryHandler = function () {
            return new \PDOException('query failed');
        };
        $runner = new MigrationRunner($pdo);
        $this->assertSame([], $runner->getAppliedMigrations());
    }

    public function testGetPendingMigrations(): void
    {
        $runner = new MigrationRunner($this->makePdo(['v1'], 0, []));
        $runner->register(new FakeLegacyMigration('v1'));
        $runner->register(new FakeLegacyMigration('v2'));

        $this->assertSame(['v2'], $runner->getPendingMigrations());
    }

    public function testGetStatusAndPrintStatus(): void
    {
        $runner = new MigrationRunner($this->makePdo(['v1'], 0, []));
        $runner->register(new FakeLegacyMigration('v1'));
        $runner->register(new FakeLegacyMigration('v2'));

        $status = $runner->getStatus();
        $this->assertCount(2, $status);
        $this->assertSame('Applied', $status[0]['status']);
        $this->assertSame('Pending', $status[1]['status']);

        ob_start();
        $runner->printStatus();
        $output = $this->readOutput();
        $this->assertStringContainsString('Migration Status', $output);
        $this->assertStringContainsString('Pending migrations: 1', $output);
    }

    public function testFailuresInsideTableAndBatchHelpersAreSwallowed(): void
    {
        $pdo = $this->makePdo([], 3, ['v1']);
        $pdo->execHandler = function () {
            return new \PDOException('table failed');
        };
        $runner = new MigrationRunner($pdo);
        $this->assertSame([], $runner->getAppliedMigrations());

        $pdo = $this->makePdo([], 3, ['v1']);
        $pdo->queryHandler = function (string $sql) {
            if (strpos($sql, 'SELECT MAX(batch)') !== false) {
                return new \PDOException('batch failed');
            }

            return new FakeStatement();
        };
        $runner = new MigrationRunner($pdo);
        $this->assertSame([], $runner->rollbackBatch());

        $pdo = $this->makePdo([], 3, ['v1']);
        $pdo->prepareHandler = function (string $sql) {
            if (strpos($sql, 'WHERE batch = ?') !== false) {
                return new \PDOException('batch list failed');
            }

            return new FakeStatement();
        };
        $runner = new MigrationRunner($pdo);
        $this->assertSame([], $runner->rollbackBatch());
    }

    public function testRemoveMigrationRecordFailureIsSwallowed(): void
    {
        $pdo = $this->makePdo([], 0, []);
        $pdo->prepareHandler = function (string $sql) {
            if (strpos($sql, 'DELETE FROM db_migrations') !== false) {
                return new \PDOException('delete failed');
            }

            return new FakeStatement();
        };
        $runner = new MigrationRunner($pdo);
        $migration = new FakeLegacyMigration('v1');
        $runner->register($migration);

        ob_start();
        $this->assertTrue($runner->rollback('v1'));
        $this->readOutput();
    }

    public function testMigrationPayloadClassesAndSqlBuilders(): void
    {
        $migration = new CreateBiTransactionsDupeTable();
        $this->assertSame('001_create_bi_transactions_dupe_table', $migration->getVersion());
        $this->assertStringContainsString('duplicate review', $migration->getDescription());

        $pdo = new FakePdo();
        $this->assertTrue($migration->up($pdo));
        $this->assertSame(1, $pdo->beginCount);
        $this->assertSame(1, $pdo->commitCount);
        $this->assertGreaterThanOrEqual(4, count($pdo->execCalls));
        $this->assertCount(1, $pdo->prepareCalls);

        $pdo = new FakePdo();
        $this->assertTrue($migration->down($pdo));
        $this->assertSame(1, $pdo->commitCount);
    }

    public function testMigrationUpAndDownWrapPdoFailures(): void
    {
        $migration = new CreateBiTransactionsDupeTable();

        $pdo = new FakePdo();
        $pdo->execHandler = function () {
            return new \PDOException('up sql failed');
        };

        try {
            $migration->up($pdo);
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Migration up failed', $e->getMessage());
            $this->assertSame(1, $pdo->rollBackCount);
        }

        $pdo = new FakePdo();
        $pdo->execHandler = function () {
            return new \PDOException('down sql failed');
        };

        try {
            $migration->down($pdo);
            $this->fail('Expected RuntimeException');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Migration down failed', $e->getMessage());
            $this->assertSame(1, $pdo->rollBackCount);
        }
    }

    private function readOutput(): string
    {
        return (string) ob_get_clean();
    }

    private function makePdo(array $applied, int $batch, array $batchMigrations): FakePdo
    {
        $pdo = new FakePdo();
        $pdo->queryHandler = function (string $sql) use ($applied, $batch) {
            $statement = new FakeStatement();

            if (strpos($sql, 'SELECT version FROM db_migrations ORDER BY executed_at') !== false) {
                $statement->rows = $applied;
                return $statement;
            }

            if (strpos($sql, 'SELECT MAX(batch)') !== false) {
                if ($batch > 0) {
                    $statement->rows = [['batch' => $batch]];
                }

                return $statement;
            }

            return $statement;
        };

        $pdo->prepareHandler = function (string $sql) use ($batchMigrations) {
            $statement = new FakeStatement();

            if (strpos($sql, 'WHERE batch = ?') !== false) {
                $statement->rows = $batchMigrations;
            }

            return $statement;
        };

        return $pdo;
    }
}
