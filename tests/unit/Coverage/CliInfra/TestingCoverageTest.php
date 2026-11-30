<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra;

use Ksfraser\FaBankImport\Testing\Seeder;
use Ksfraser\FaBankImport\Testing\SeederFactory;
use Ksfraser\FaBankImport\Testing\Seeders\PartnerSeeder;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class TestingCoverageTest extends TestCase
{
    public function testPartnerSeederMetadataAndSeed(): void
    {
        $pdo = $this->sqlitePdo();
        $pdo->exec("INSERT INTO bi_partners_data (name, partner_type) VALUES ('Existing', 'customer')");

        $seeder = new PartnerSeeder();
        $this->assertSame('PartnerSeeder', $seeder->name());
        $this->assertSame(30, $seeder->recordCount());
        $this->assertStringContainsString('15 customer + 10 supplier + 5 bank', $seeder->description());

        $seeder->seed($pdo);

        $this->assertSame(30, (int) $pdo->query('SELECT COUNT(*) FROM bi_partners_data')->fetchColumn());
        $this->assertSame(0, (int) $pdo->query("SELECT COUNT(*) FROM bi_partners_data WHERE name = 'Existing'")->fetchColumn());
        $this->assertSame(15, (int) $pdo->query("SELECT COUNT(*) FROM bi_partners_data WHERE partner_type = 'customer'")->fetchColumn());
        $this->assertSame(10, (int) $pdo->query("SELECT COUNT(*) FROM bi_partners_data WHERE partner_type = 'supplier'")->fetchColumn());
        $this->assertSame(5, (int) $pdo->query("SELECT COUNT(*) FROM bi_partners_data WHERE partner_type = 'bank'")->fetchColumn());
    }

    public function testPartnerSeederCustomCountsAndRandomDateBranches(): void
    {
        $pdo = $this->sqlitePdo();
        $seeder = new PartnerSeeder(2, 1);
        $this->assertSame(8, $seeder->recordCount());
        $this->assertStringContainsString('2 customer + 1 supplier + 5 bank', $seeder->description());
        $seeder->seed($pdo);
        $this->assertGreaterThanOrEqual(6, (int) $pdo->query('SELECT COUNT(*) FROM bi_partners_data')->fetchColumn());

        $method = new \ReflectionMethod(PartnerSeeder::class, 'randomRecentDate');
        $method->setAccessible(true);
        $sawNull = false;
        $sawTimestamp = false;
        for ($i = 0; $i < 200; $i++) {
            $value = $method->invoke($seeder);
            if ($value === null) {
                $sawNull = true;
            } else {
                $sawTimestamp = true;
            }
        }

        $this->assertTrue($sawTimestamp);
        $this->assertTrue($sawNull);
    }

    public function testSeederFactoryRegistrationAndExecution(): void
    {
        $pdo = $this->sqlitePdo();
        $factory = new SeederFactory($pdo);
        $seeder = new PartnerSeeder();
        $fake = new CoverageFakeSeeder('FakeSeeder', 'Fake description', 4);

        $this->assertSame($factory, $factory->register($seeder));
        $this->assertTrue($factory->has('PartnerSeeder'));
        $this->assertFalse($factory->has('MissingSeeder'));
        $this->assertSame(['PartnerSeeder' => 'Seed 15 customer + 10 supplier + 5 bank partners with realistic names and occurrence patterns'], $factory->list());
        $this->assertSame(30, $factory->totalRecordCount());

        $factory->register($fake);
        $this->assertSame(34, $factory->totalRecordCount());
        $this->assertSame(4, $factory->run('FakeSeeder'));
        $this->assertSame(
            ['PartnerSeeder' => 30, 'FakeSeeder' => 4],
            $factory->runAll()
        );
    }

    public function testSeederFactoryRunErrorsAreWrapped(): void
    {
        $factory = new SeederFactory($this->sqlitePdo());

        try {
            $factory->run('MissingSeeder');
            $this->fail('InvalidArgumentException expected');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Seeder not found: MissingSeeder', $e->getMessage());
        }

        $failure = new CoverageFakeSeeder('BrokenSeeder', 'Broken', 1);
        $failure->error = new RuntimeException('seed failed');
        $factory->register($failure);

        try {
            $factory->run('BrokenSeeder');
            $this->fail('RuntimeException expected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Seeder BrokenSeeder failed: seed failed', $e->getMessage());
            $this->assertNotNull($e->getPrevious());
        }

        try {
            $factory->runAll();
            $this->fail('RuntimeException expected');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Seeder BrokenSeeder failed: seed failed', $e->getMessage());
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
                last_matched_ts DATETIME NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )'
        );

        return $pdo;
    }
}

class CoverageFakeSeeder implements Seeder
{
    /** @var string */
    private $name;

    /** @var string */
    private $description;

    /** @var int */
    private $count;

    /** @var \Throwable|null */
    public $error;

    public function __construct(string $name, string $description, int $count)
    {
        $this->name = $name;
        $this->description = $description;
        $this->count = $count;
    }

    public function seed(PDO $pdo): void
    {
        if ($this->error !== null) {
            throw $this->error;
        }
    }

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function recordCount(): int
    {
        return $this->count;
    }
}
