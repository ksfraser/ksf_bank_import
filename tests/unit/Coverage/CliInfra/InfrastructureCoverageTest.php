<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra;

use Ksfraser\FaBankImport\Entity\PartnerEntity;
use Ksfraser\FaBankImport\Entity\PartnerType;
use Ksfraser\FaBankImport\Exception\PartnerException;
use Ksfraser\FaBankImport\Infrastructure\Config\ConfigException;
use Ksfraser\FaBankImport\Infrastructure\Config\EnvironmentConfig;
use Ksfraser\FaBankImport\Infrastructure\Database\MigrationException;
use Ksfraser\FaBankImport\Infrastructure\Database\MigrationRunner;
use Ksfraser\FaBankImport\Infrastructure\Database\Migrations\CreatePartnerTables;
use Ksfraser\FaBankImport\Infrastructure\Database\Migrations\Migration001AddOccurrenceCount;
use Ksfraser\FaBankImport\Infrastructure\Database\Migrations\Migration002AddLastMatchedTs;
use Ksfraser\FaBankImport\Infrastructure\Database\PartnerRepositoryPdoImpl;
use Ksfraser\FaBankImport\Infrastructure\Error\ErrorHandler;
use Ksfraser\FaBankImport\Infrastructure\Factory\PartnerServiceFactory;
use Ksfraser\FaBankImport\Infrastructure\Logger\FileLogger;
use Ksfraser\FaBankImport\Infrastructure\Logger\NullLogger;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakeMigration;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakePdo;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakeStatement;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\RecordingLogger;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

require_once __DIR__ . '/Support/FakePdo.php';
require_once __DIR__ . '/Support/RecordingLogger.php';

class InfrastructureCoverageTest extends TestCase
{
    public function testEnvironmentDefaultsAndAccessors(): void
    {
        $this->withCleanEnvironment(function (): void {
            $config = new EnvironmentConfig();

            $this->assertSame('localhost', $config->getString('database.host'));
            $this->assertSame(3306, $config->getInt('database.port'));
            $this->assertFalse($config->getBool('app.debug'));
            $this->assertSame('fallback', $config->get('missing.path', 'fallback'));
            $this->assertSame('fallback', $config->getString('missing.path', 'fallback'));
            $this->assertSame(7, $config->getInt('missing.path', 7));
            $this->assertTrue($config->getBool('missing.path', true));
            $this->assertTrue($config->isDevelopment());
            $this->assertFalse($config->isTest());
            $this->assertFalse($config->isDebug());
            $this->assertSame('development', $config->getEnvironment());
            $this->assertSame(
                'mysql:host=localhost;port=3306;dbname=fa_bank_import;charset=utf8mb4',
                $config->getDatabaseDsn()
            );
            $this->assertSame('root', $config->getDatabaseCredentials()['user']);
            $config->validate();

            $testConfig = new EnvironmentConfig('test');
            $this->assertTrue($testConfig->isTest());
            $this->assertFalse($testConfig->isDevelopment());
        });
    }

    public function testEnvironmentOverridesAndBooleanParsing(): void
    {
        $this->withCleanEnvironment(function (): void {
            $_ENV['APP_ENV'] = 'uat';
            $_ENV['DB_HOST'] = 'db.internal';
            $_ENV['DB_PORT'] = '3307';
            $_ENV['DB_NAME'] = 'custom_db';
            $_ENV['DB_USER'] = 'custom_user';
            $_ENV['DB_PASS'] = 'secret';
            $_ENV['DB_CHARSET'] = 'latin1';
            $_ENV['TEST_DB_DSN'] = 'sqlite::memory:';
            $_ENV['APP_DEBUG'] = 'yes';
            $_ENV['LOG_ENABLED'] = 'off';
            $_ENV['TRANSACTION_TYPES'] = 'C,D';
            $_ENV['TRANSACTION_MAX_AMOUNT'] = '42.50';
            $_ENV['MIGRATIONS_TABLE'] = 'custom_migrations';

            $config = new EnvironmentConfig();

            $this->assertSame('uat', $config->getEnvironment());
            $this->assertSame('db.internal', $config->getString('database.host'));
            $this->assertSame(3307, $config->getInt('database.port'));
            $this->assertSame('sqlite::memory:', $config->getString('test_database.dsn'));
            $this->assertTrue($config->getBool('app.debug'));
            $this->assertFalse($config->getBool('logging.enabled'));
            $this->assertSame(['C', 'D'], $config->get('transaction.types'));
            $this->assertSame(42.5, $config->get('transaction.max_amount'));
            $this->assertSame('custom_migrations', $config->getString('migrations.table'));
            $this->assertSame(
                'mysql:host=db.internal;port=3307;dbname=custom_db;charset=latin1',
                $config->getDatabaseDsn()
            );
            $this->assertSame('secret', $config->getDatabaseCredentials()['password']);

            $truthy = ['true', '1', 'yes', 'on'];
            foreach ($truthy as $value) {
                $_ENV['APP_DEBUG'] = $value;
                $this->assertTrue((new EnvironmentConfig())->isDebug(), $value);
            }

            $falsey = ['false', '0', 'no', 'off', ''];
            foreach ($falsey as $value) {
                $_ENV['APP_DEBUG'] = $value;
                $this->assertFalse((new EnvironmentConfig())->isDebug(), $value);
            }

            $_ENV['APP_DEBUG'] = 1;
            $this->assertTrue((new EnvironmentConfig())->isDebug());
            $_ENV['APP_DEBUG'] = 0;
            $this->assertFalse((new EnvironmentConfig())->isDebug());
        });
    }

    public function testEnvironmentRequiredAccessorsThrowAndValidateFailure(): void
    {
        $this->withCleanEnvironment(function (): void {
            $config = new EnvironmentConfig();

            foreach (['getString', 'getInt', 'getBool'] as $method) {
                try {
                    $config->{$method}('test_database.dsn');
                    $this->fail($method . ' should have thrown');
                } catch (ConfigException $e) {
                    $this->assertStringContainsString('Required configuration key not found', $e->getMessage());
                }
            }

            $property = new ReflectionProperty(EnvironmentConfig::class, 'config');
            $property->setAccessible(true);
            $property->setValue($config, []);

            $this->expectException(ConfigException::class);
            $this->expectExceptionMessage('Missing required configuration: database.host');
            $config->validate();
        });
    }

    public function testErrorHandlerSuccessAndRecovery(): void
    {
        $logger = new RecordingLogger();
        $handler = new ErrorHandler($logger);

        $this->assertSame(42, $handler->handle(function () {
            return 42;
        }, 'answer'));

        $recovered = $handler->handleWithRecovery(
            function (): void {
                throw new RuntimeException('boom');
            },
            function (\Throwable $e): string {
                return 'recovered:' . $e->getMessage();
            },
            'recovery'
        );

        $this->assertSame('recovered:boom', $recovered);
        $this->assertTrue($logger->hasLevel('debug'));
        $this->assertTrue($logger->hasLevel('info'));
        $this->assertTrue($logger->hasLevel('critical'));
        $this->assertTrue($logger->hasLevel('warning'));
    }

    public function testErrorHandlerRethrowsPartnerAndUnexpectedExceptions(): void
    {
        $logger = new RecordingLogger();
        $handler = new ErrorHandler($logger);

        try {
            $handler->handle(function (): void {
                throw new PartnerException('partner failed');
            }, 'partner');
            $this->fail('PartnerException expected');
        } catch (PartnerException $e) {
            $this->assertSame('partner failed', $e->getMessage());
        }

        try {
            $handler->handle(function (): void {
                throw new RuntimeException('unexpected');
            }, 'unexpected');
            $this->fail('RuntimeException expected');
        } catch (RuntimeException $e) {
            $this->assertSame('unexpected', $e->getMessage());
        }

        $handler->logException(new PartnerException('logged partner'), 'ctx');
        $handler->logException(new RuntimeException('logged generic'), 'ctx');

        $this->assertTrue($logger->hasLevel('error'));
        $this->assertTrue($logger->hasLevel('critical'));
    }

    public function testFileLoggerWritesAllLevelsAndCreatesDirectory(): void
    {
        $root = sys_get_temp_dir() . '/ksf_bank_import_cov_' . uniqid('', true);
        $path = $root . '/nested/app.log';
        $logger = new FileLogger($path);

        $this->assertDirectoryExists($root . '/nested');

        $logger->emergency('e');
        $logger->alert('a');
        $logger->critical('c');
        $logger->error('er');
        $logger->warning('w');
        $logger->notice('n');
        $logger->info('i');
        $logger->debug('d');
        $logger->log('custom', 'x', ['key' => 'value']);

        $content = (string) file_get_contents($path);
        foreach (['EMERGENCY', 'ALERT', 'CRITICAL', 'ERROR', 'WARNING', 'NOTICE', 'INFO', 'DEBUG', 'CUSTOM'] as $level) {
            $this->assertStringContainsString($level, $content);
        }
        $this->assertStringContainsString('{"key":"value"}', $content);

        unlink($path);
        rmdir($root . '/nested');
        rmdir($root);
    }

    public function testNullLoggerAcceptsAllCalls(): void
    {
        $logger = new NullLogger();
        $logger->emergency('m');
        $logger->alert('m');
        $logger->critical('m');
        $logger->error('m');
        $logger->warning('m');
        $logger->notice('m');
        $logger->info('m');
        $logger->debug('m');
        $logger->log('info', 'm');

        $this->assertTrue(true);
    }

    public function testPartnerServiceFactoryBuildsServicesAndReusesSingletons(): void
    {
        $factory = new PartnerServiceFactory();
        $pdo = $this->sqlitePdo();

        $repository = $factory->createPartnerRepository($pdo);
        $this->assertInstanceOf(PartnerRepositoryPdoImpl::class, $repository);

        $extractor = $factory->createKeywordExtractor();
        $this->assertSame($extractor, $factory->createKeywordExtractor());

        $scorer = $factory->createScoringEngine();
        $this->assertSame($scorer, $factory->createScoringEngine());

        $this->assertNotNull($factory->createPartnerSearchService($pdo));
        $this->assertNotNull($factory->createPartnerDataService($pdo));

        PartnerServiceFactory::reset();
        $this->assertNotSame($extractor, $factory->createKeywordExtractor());
        $this->assertNotSame($scorer, $factory->createScoringEngine());
    }

    public function testInfrastructureMigrationRunnerSuccessAndStatus(): void
    {
        $pdo = new FakePdo();
        $selectStatement = new FakeStatement();
        $selectStatement->columnValue = false;

        $pdo->queryHandler = function (string $sql) {
            $statement = new FakeStatement();
            if (strpos($sql, 'SELECT MAX(batch)') !== false) {
                $statement->columnValue = null;
            } elseif (strpos($sql, 'SELECT migration') !== false) {
                $statement->rows = ['alpha'];
            } else {
                $statement->rows = [];
            }
            return $statement;
        };
        $pdo->prepareHandler = function (string $sql) use ($selectStatement) {
            if (strpos($sql, 'SELECT 1 FROM') !== false) {
                return $selectStatement;
            }
            return new FakeStatement();
        };

        $runner = new MigrationRunner($pdo);
        $migration = new FakeMigration('alpha');

        $this->assertSame(['alpha'], $runner->runPending([$migration]));
        $this->assertSame(['alpha'], $runner->getExecuted());
        $this->assertSame(['alpha' => true], $runner->getStatus([$migration]));

        $selectStatement->columnValue = 1;
        $this->assertSame([], $runner->runPending([$migration]));
    }

    public function testInfrastructureMigrationRunnerSkipsAppliedMigrations(): void
    {
        $pdo = new FakePdo();
        $statement = new FakeStatement();
        $statement->columnValue = 1;
        $pdo->prepareHandler = function () use ($statement) {
            return $statement;
        };
        $pdo->queryHandler = function () {
            $statement = new FakeStatement();
            $statement->columnValue = null;
            return $statement;
        };

        $runner = new MigrationRunner($pdo);
        $migration = new FakeMigration('alpha');

        $this->assertSame([], $runner->runPending([$migration]));
    }

    public function testInfrastructureMigrationRunnerFailurePaths(): void
    {
        $pdo = new FakePdo();
        $pdo->queryHandler = function () {
            $statement = new FakeStatement();
            $statement->columnValue = null;
            return $statement;
        };
        $pdo->prepareHandler = function (string $sql) {
            $statement = new FakeStatement();
            if (strpos($sql, 'SELECT 1 FROM') !== false) {
                $statement->columnValue = false;
            }
            return $statement;
        };

        $runner = new MigrationRunner($pdo);

        $migration = new FakeMigration('alpha');
        $migration->upError = new RuntimeException('up failed');
        try {
            $runner->runPending([$migration]);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Migration failed: alpha', $e->getMessage());
        }

        $recordFailure = new FakeMigration('beta');
        $pdo->prepareHandler = function (string $sql) {
            $statement = new FakeStatement();
            if (strpos($sql, 'SELECT 1 FROM') !== false) {
                $statement->columnValue = false;
            } elseif (strpos($sql, 'INSERT INTO') !== false) {
                $statement->executeHandler = function (): void {
                    throw new PDOException('insert failed');
                };
            }
            return $statement;
        };
        try {
            $runner->runPending([$recordFailure]);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Failed to record migration', $e->getMessage());
        }

        $pdo->prepareHandler = function (): void {
            throw new PDOException('prepare failed');
        };
        try {
            $runner->runPending([$recordFailure]);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Failed to check migration status', $e->getMessage());
        }

        $pdo->queryHandler = function (): void {
            throw new PDOException('query failed');
        };
        $pdo->prepareHandler = null;
        try {
            $runner->runPending([$recordFailure]);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Failed to get last batch', $e->getMessage());
        }

        try {
            $runner->getExecuted();
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Failed to retrieve executed migrations', $e->getMessage());
        }
    }

    public function testInfrastructureMigrationRunnerInitializeFailure(): void
    {
        $pdo = new FakePdo();
        $pdo->execHandler = function (): void {
            throw new PDOException('create failed');
        };

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('Failed to initialize migrations table');
        new MigrationRunner($pdo);
    }

    public function testInfrastructureMigrationRunnerRollbackPaths(): void
    {
        $pdo = new FakePdo();
        $pdo->queryHandler = function (string $sql) {
            $statement = new FakeStatement();
            if (strpos($sql, 'SELECT MAX(batch)') !== false) {
                $statement->columnValue = 2;
            }
            return $statement;
        };
        $pdo->prepareHandler = function (string $sql) {
            $statement = new FakeStatement();
            if (strpos($sql, 'WHERE batch =') !== false) {
                $statement->rows = ['second', 'first'];
            }
            return $statement;
        };

        $runner = new MigrationRunner($pdo);
        $first = new FakeMigration('first');
        $second = new FakeMigration('second');

        $this->assertSame(['first', 'second'], $runner->rollbackLast(['first' => $first, 'second' => $second]));

        try {
            $runner->rollbackLast(['first' => $first]);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Migration not found: second', $e->getMessage());
        }

        $second->downError = new RuntimeException('down failed');
        try {
            $runner->rollbackLast(['first' => $first, 'second' => $second]);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Rollback failed: second', $e->getMessage());
        }

        $pdo->prepareHandler = function (string $sql) {
            $statement = new FakeStatement();
            if (strpos($sql, 'WHERE batch =') !== false) {
                $statement->rows = ['first'];
            } elseif (strpos($sql, 'DELETE FROM') !== false) {
                $statement->executeHandler = function (): void {
                    throw new PDOException('delete failed');
                };
            }
            return $statement;
        };
        try {
            $runner->rollbackLast(['first' => $first]);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Failed to forget migration', $e->getMessage());
        }

        $pdo->queryHandler = function () {
            $statement = new FakeStatement();
            $statement->columnValue = null;
            return $statement;
        };
        $this->assertSame([], $runner->rollbackLast([]));

        $pdo->prepareHandler = function (): void {
            throw new PDOException('batch query failed');
        };
        $pdo->queryHandler = function (string $sql) {
            $statement = new FakeStatement();
            if (strpos($sql, 'SELECT MAX(batch)') !== false) {
                $statement->columnValue = 2;
            }
            return $statement;
        };
        try {
            $runner->rollbackLast(['first' => $first]);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Failed to retrieve batch migrations', $e->getMessage());
        }
    }

    public function testPartnerTablesMigrationSuccessAndFailures(): void
    {
        $pdo = new FakePdo();
        $migration = new CreatePartnerTables();
        $migration->up($pdo);
        $this->assertCount(1, $pdo->execCalls);
        $this->assertStringContainsString('0_bi_partners_data', $pdo->execCalls[0]);
        $this->assertStringContainsString('CONSTRAINT `idx` UNIQUE', $pdo->execCalls[0]);
        $migration->down($pdo);
        $this->assertCount(2, $pdo->execCalls);

        $failing = new FakePdo();
        $failing->execHandler = function (): void {
            throw new PDOException('create failed');
        };
        try {
            $migration->up($failing);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Failed to create bi_partners_data table', $e->getMessage());
        }

        $failingDown = new FakePdo();
        $failingDown->execHandler = function (): void {
            throw new PDOException('drop failed');
        };
        try {
            $migration->down($failingDown);
            $this->fail('MigrationException expected');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Failed to drop bi_partners_data table', $e->getMessage());
        }
    }

    public function testNumberedMigrationsUpAndDown(): void
    {
        $pdo = new FakePdo();
        $one = new Migration001AddOccurrenceCount();
        $this->assertSame('20260416_140000_add_occurrence_count', $one->name());
        $this->assertSame('001', $one->version());
        $this->assertStringContainsString('occurrence_count', $one->description());
        $one->up($pdo);
        $one->down($pdo);
        $this->assertCount(9, $pdo->execCalls);
        $this->assertStringContainsString('DROP INDEX IF EXISTS `idx`', implode("\n", $pdo->execCalls));
        $this->assertStringContainsString('idx_partner_keyword', implode("\n", $pdo->execCalls));

        $two = new Migration002AddLastMatchedTs();
        $this->assertSame('20260416_150000_add_last_matched_ts', $two->name());
        $this->assertSame('002', $two->version());
        $this->assertStringContainsString('last_matched_ts', $two->description());
        $two->up($pdo);
        $two->down($pdo);
        $this->assertCount(12, $pdo->execCalls);
    }

    public function testPartnerRepositoryPdoImplCrudAndSearch(): void
    {
        $pdo = $this->sqlitePdo();
        $repository = new PartnerRepositoryPdoImpl($pdo);

        $id = $repository->create(new PartnerEntity(0, 'Acme', PartnerType::CUSTOMER));
        $this->assertGreaterThan(0, $id);
        $this->assertSame('Acme', $repository->getById($id)->name());
        $this->assertNull($repository->getById(999));
        $this->assertSame($id, $repository->getByName('Acme', PartnerType::CUSTOMER)->id());
        $this->assertNull($repository->getByName('Missing', PartnerType::CUSTOMER));
        $this->assertTrue($repository->exists($id));
        $this->assertFalse($repository->exists(999));

        $secondId = $repository->create(new PartnerEntity(
            0,
            'Acme Supplies',
            PartnerType::SUPPLIER,
            3,
            new \DateTime('2026-04-16 12:00:00')
        ));
        $this->assertGreaterThan(0, $secondId);

        $this->assertCount(2, $repository->searchByPattern('Acme'));
        $this->assertCount(1, $repository->searchByPattern('Acme', PartnerType::SUPPLIER));
        $this->assertCount(1, $repository->getByType(PartnerType::CUSTOMER));
        $this->assertCount(1, $repository->getByType(PartnerType::SUPPLIER));

        $repository->update(new PartnerEntity($id, 'Acme Updated', PartnerType::CUSTOMER, 4, null));
        $this->assertSame('Acme Updated', $repository->getById($id)->name());

        try {
            $repository->update(new PartnerEntity(0, 'Bad', PartnerType::CUSTOMER));
            $this->fail('InvalidArgumentException expected');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Cannot update partner with id = 0', $e->getMessage());
        }

        $this->assertTrue($repository->delete($id));
        $this->assertFalse($repository->delete($id));
        $this->assertFalse($repository->delete(999));
    }

    private function withCleanEnvironment(callable $callback): void
    {
        $original = $_ENV;
        $keys = [
            'APP_ENV', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASS', 'DB_CHARSET',
            'TEST_DB_DSN', 'TEST_DB_USER', 'TEST_DB_PASS', 'APP_DEBUG', 'APP_LOG_LEVEL',
            'LOG_PATH', 'LOG_ENABLED', 'TRANSACTION_MAX_AMOUNT', 'TRANSACTION_TYPES',
            'MIGRATIONS_TABLE', 'MIGRATIONS_PATH',
        ];
        foreach ($keys as $key) {
            unset($_ENV[$key]);
        }

        try {
            $callback();
        } finally {
            $_ENV = $original;
        }
    }

    private function sqlitePdo(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec(
            'CREATE TABLE bi_partners_data (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name VARCHAR(255) NOT NULL,
                partner_type VARCHAR(50) NOT NULL,
                occurrence_count INTEGER DEFAULT 0,
                last_matched_ts DATETIME NULL
            )'
        );

        return $pdo;
    }
}
