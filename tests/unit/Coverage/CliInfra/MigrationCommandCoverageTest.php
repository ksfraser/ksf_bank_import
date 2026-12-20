<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra;

use Ksfraser\FaBankImport\Cli\Commands\MigrationCommand;
use Ksfraser\FaBankImport\Infrastructure\Database\MigrationRunner;
use Ksfraser\FaBankImport\Infrastructure\Database\Migrations\CreatePartnerTables;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakeMigration;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakePdo;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakeStatement;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/FakePdo.php';
require_once __DIR__ . '/Support/RecordingLogger.php';

class MigrationCommandCoverageTest extends TestCase
{
    /** @var array<string,mixed> */
    private $envBackup = [];

    protected function setUp(): void
    {
        $this->envBackup = $_ENV;
    }

    protected function tearDown(): void
    {
        $_ENV = $this->envBackup;
    }

    public function testConstructorBuildsRunnerFromEnvironment(): void
    {
        $database = $this->createTemporaryDatabase();

        if ($database === null) {
            $this->markTestSkipped('MySQL is not available for the constructor path');
        }

        $_ENV['DB_HOST'] = '127.0.0.1';
        $_ENV['DB_PORT'] = '3306';
        $_ENV['DB_NAME'] = $database;
        $_ENV['DB_USER'] = 'root';
        $_ENV['DB_PASS'] = '';

        try {
            $command = new MigrationCommand(new RecordingLogger());

            $this->assertInstanceOf(MigrationCommand::class, $command);
            $this->assertSame('migrate', $command->name());
            $this->assertSame('Manage database migrations', $command->description());
            $this->assertStringContainsString('SUBCOMMANDS:', $command->help());
        } finally {
            $command = null;
            $pdo = null;
            $this->dropTemporaryDatabase($database);
        }
    }

    public function testDefaultMigrationsIncludePartnerSchemaEvolution(): void
    {
        $command = (new \ReflectionClass(MigrationCommand::class))->newInstanceWithoutConstructor();

        $register = new \ReflectionMethod(MigrationCommand::class, 'registerMigrations');
        $register->setAccessible(true);
        $register->invoke($command);

        $property = new \ReflectionProperty(MigrationCommand::class, 'migrations');
        $property->setAccessible(true);
        $migrations = $property->getValue($command);

        $this->assertSame([
            '20260416_140000_create_partner_tables',
            '20260416_140000_add_occurrence_count',
            '20260416_150000_add_last_matched_ts',
            '20261201_090000_create_posting_audit_tables',
            '20261207_090000_create_gc_split_tables',
        ], array_map(fn($migration) => $migration->name(), $migrations));
    }

    public function testConstructorWrapsConnectionFailure(): void
    {
        $_ENV['DB_HOST'] = '127.0.0.1';
        $_ENV['DB_PORT'] = '1';
        $_ENV['DB_NAME'] = 'missing';
        $_ENV['DB_USER'] = 'root';
        $_ENV['DB_PASS'] = '';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Failed to initialize database');

        new MigrationCommand(new RecordingLogger());
    }

    public function testUpAppliesPendingMigrations(): void
    {
        $pdo = $this->makePdo([], [0], []);
        $logger = new RecordingLogger();
        $command = $this->makeCommand($pdo, [new CreatePartnerTables()], $logger);

        ob_start();
        $this->assertSame(0, $command->execute(['_positional' => ['up']]));
        $this->assertStringContainsString('Running pending migrations', $this->readOutput());
        $this->assertTrue($logger->hasLevel('info'));
    }

    public function testUpReportsNoPendingMigrations(): void
    {
        $migration = new CreatePartnerTables();
        $pdo = $this->makePdo([$migration->name()], [0], []);
        $command = $this->makeCommand($pdo, [$migration], new RecordingLogger());

        ob_start();
        $this->assertSame(0, $command->execute(['_positional' => ['up']]));
        $this->assertStringContainsString('No pending migrations to run', $this->readOutput());
    }

    public function testUpReportsFailure(): void
    {
        $pdo = $this->makePdo([], [0], []);
        $pdo->execHandler = function (string $sql) {
            if (stripos($sql, 'CREATE TABLE IF NOT EXISTS `0_bi_partners_data`') !== false) {
                return new \PDOException('up failed');
            }

            return null;
        };
        $logger = new RecordingLogger();
        $command = $this->makeCommand($pdo, [new CreatePartnerTables()], $logger);

        $this->assertSame(1, $command->execute(['_positional' => ['up']]));
        $this->assertTrue($logger->hasLevel('error'));
    }

    public function testDownRollsBackLastBatch(): void
    {
        $migration = new CreatePartnerTables();
        $pdo = $this->makePdo([$migration->name()], [1], [$migration->name()]);
        $logger = new RecordingLogger();
        $command = $this->makeCommand($pdo, [$migration], $logger);

        ob_start();
        $this->assertSame(0, $command->execute(['_positional' => ['down']]));
        $this->assertStringContainsString('Rolled back 1 migration', $this->readOutput());
        $this->assertTrue($logger->hasLevel('info'));
    }

    public function testDownReportsNothingToRollback(): void
    {
        $migration = new CreatePartnerTables();
        $pdo = $this->makePdo([], [0], []);
        $command = $this->makeCommand($pdo, [$migration], new RecordingLogger());

        ob_start();
        $this->assertSame(0, $command->execute(['_positional' => ['down']]));
        $this->assertStringContainsString('No migrations to rollback', $this->readOutput());
    }

    public function testDownReportsMissingMigrationAndFailure(): void
    {
        $migration = new CreatePartnerTables();
        $pdo = $this->makePdo([], [1], ['unknown_migration']);
        $logger = new RecordingLogger();
        $command = $this->makeCommand($pdo, [$migration], $logger);

        $this->assertSame(1, $command->execute(['_positional' => ['down']]));
        $this->assertTrue($logger->hasLevel('error'));

        $pdo = $this->makePdo([], [1], [$migration->name()]);
        $pdo->execHandler = function (string $sql) {
            if (stripos($sql, 'DROP TABLE IF EXISTS `0_bi_partners_data`') !== false) {
                return new \PDOException('down failed');
            }

            return null;
        };
        $command = $this->makeCommand($pdo, [$migration], new RecordingLogger());

        $this->assertSame(1, $command->execute(['_positional' => ['down']]));
    }

    public function testStatusReportsExecutedAndPending(): void
    {
        $executed = new CreatePartnerTables();
        $pdo = $this->makePdo([$executed->name()], [0], []);
        $command = $this->makeCommand($pdo, [$executed], new RecordingLogger());

        ob_start();
        $this->assertSame(0, $command->execute(['_positional' => ['status']]));
        $output = $this->readOutput();
        $this->assertStringContainsString('Executed Migrations (1)', $output);
        $this->assertStringContainsString('All migrations have been applied', $output);

        $pending = new CreatePartnerTables();
        $pdo = $this->makePdo([], [0], []);
        $command = $this->makeCommand($pdo, [$pending], new RecordingLogger());

        ob_start();
        $this->assertSame(0, $command->execute(['_positional' => ['status']]));
        $output = $this->readOutput();
        $this->assertStringContainsString('No migrations have been executed yet', $output);
        $this->assertStringContainsString('Pending Migrations', $output);
    }

    public function testStatusUsesPlaceholderForUnknownPendingDescription(): void
    {
        $migration = new FakeMigration('first_name', 'Description');
        $migration->nameSequence = ['first_name', 'first_name', 'third_name'];
        $pdo = $this->makePdo([], [0], []);
        $command = $this->makeCommand($pdo, [$migration], new RecordingLogger());

        ob_start();
        $this->assertSame(0, $command->execute(['_positional' => ['status']]));
        $this->assertStringContainsString('(no description)', $this->readOutput());
    }

    public function testStatusReportsFailure(): void
    {
        $pdo = $this->makePdo([], [0], []);
        $pdo->queryHandler = function () {
            return new \PDOException('status failed');
        };
        $command = $this->makeCommand($pdo, [new CreatePartnerTables()], new RecordingLogger());

        $this->assertSame(1, $command->execute(['_positional' => ['status']]));
    }

    public function testRefreshRollsBackThenReapplies(): void
    {
        $migration = new CreatePartnerTables();
        $pdo = $this->makePdo([$migration->name()], [1, 0], [$migration->name()]);
        $logger = new RecordingLogger();
        $command = $this->makeCommand($pdo, [$migration], $logger);

        ob_start();
        $this->assertSame(0, $command->execute(['_positional' => ['refresh']]));
        $output = $this->readOutput();
        $this->assertStringContainsString('Rolling back all migrations', $output);
        $this->assertStringContainsString('Applying all migrations', $output);
        $this->assertStringContainsString('No migrations to apply', $output);
    }

    public function testRefreshWithoutAppliedMigrations(): void
    {
        $pdo = $this->makePdo([], [0], []);
        $command = $this->makeCommand($pdo, [new CreatePartnerTables()], new RecordingLogger());

        ob_start();
        $this->assertSame(0, $command->execute(['_positional' => ['refresh']]));
        $this->assertStringContainsString('Applying all migrations', $this->readOutput());
    }

    public function testRefreshReportsFailure(): void
    {
        $pdo = $this->makePdo([], [0], []);
        $pdo->queryHandler = function () {
            return new \PDOException('refresh failed');
        };
        $logger = new RecordingLogger();
        $command = $this->makeCommand($pdo, [new CreatePartnerTables()], $logger);

        $this->assertSame(1, $command->execute(['_positional' => ['refresh']]));
        $this->assertTrue($logger->hasLevel('error'));
    }

    public function testExecuteDefaultsToStatusAndCatchesUnexpectedErrors(): void
    {
        $pdo = $this->makePdo([], [0], []);
        $command = $this->makeCommand($pdo, [new CreatePartnerTables()], new RecordingLogger());

        ob_start();
        $this->assertSame(0, $command->execute());
        $this->assertStringContainsString('Migration Status', $this->readOutput());

        $this->assertSame(1, $command->execute(['_positional' => new \stdClass()]));
    }

    private function makeCommand(FakePdo $pdo, array $migrations, RecordingLogger $logger): MigrationCommand
    {
        $command = (new \ReflectionClass(MigrationCommand::class))->newInstanceWithoutConstructor();

        $this->setPrivate($command, 'logger', $logger);
        $this->setPrivate($command, 'pdo', $pdo);
        $this->setPrivate($command, 'runner', new MigrationRunner($pdo));
        $this->setPrivate($command, 'migrations', $migrations);

        return $command;
    }

    private function setPrivate($object, string $property, $value): void
    {
        $reflection = new \ReflectionProperty(get_class($object), $property);
        $reflection->setAccessible(true);
        $reflection->setValue($object, $value);
    }

    private function makePdo(array $applied, array $latestBatches, array $batchMigrations): FakePdo
    {
        $pdo = new FakePdo();
        $maxQueries = 0;

        $pdo->queryHandler = function (string $sql) use ($applied, $latestBatches, $batchMigrations, &$maxQueries) {
            $statement = new FakeStatement();

            if (strpos($sql, 'SELECT migration FROM schema_migrations ORDER BY batch') !== false) {
                $statement->rows = $applied;
                return $statement;
            }

            if (strpos($sql, 'SELECT MAX(batch)') !== false) {
                $index = $maxQueries < count($latestBatches) ? $maxQueries : count($latestBatches) - 1;
                $maxQueries++;
                $batch = $latestBatches[$index];

                if ($batch !== null && (int) $batch > 0) {
                    $statement->columnValue = (int) $batch;
                } else {
                    $statement->columnValue = null;
                }

                return $statement;
            }

            return $statement;
        };

        $pdo->prepareHandler = function (string $sql) use ($batchMigrations, $applied) {
            $statement = new FakeStatement();

            if (strpos($sql, 'WHERE batch = ?') !== false) {
                $statement->rows = $batchMigrations;
            }

            if (strpos($sql, 'SELECT 1 FROM schema_migrations') !== false) {
                $statement->executeHandler = function (FakeStatement $stmt, $params) use ($applied) {
                    $stmt->columnValue = in_array($params[0], $applied, true) ? '1' : false;
                    return true;
                };
            }

            return $statement;
        };

        return $pdo;
    }

    private function readOutput(): string
    {
        return (string) ob_get_clean();
    }

    private function createTemporaryDatabase(): ?string
    {
        $name = 'ksf_bi_cov_' . substr(md5(uniqid('', true)), 0, 10);

        try {
            $pdo = new \PDO('mysql:host=127.0.0.1;port=3306', 'root', '', [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            ]);
            $pdo->exec('CREATE DATABASE `' . $name . '`');
        } catch (\Throwable $e) {
            return null;
        }

        return $name;
    }

    private function dropTemporaryDatabase(string $name): void
    {
        try {
            $pdo = new \PDO('mysql:host=127.0.0.1;port=3306', 'root', '', [
                \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            ]);
            $pdo->exec('DROP DATABASE IF EXISTS `' . $name . '`');
        } catch (\Throwable $e) {
        }
    }
}
