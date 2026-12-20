<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra;

use Ksfraser\FaBankImport\Repository\PdoPartnerRepository;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class RepositoryCoverageTest extends TestCase
{
    public function testCreateValidatesRequiredFields(): void
    {
        $repository = new PdoPartnerRepository($this->sqlitePdo());

        foreach ([
            [[], "Required field 'name' missing"],
            [['name' => ''], "Required field 'name' missing"],
            [['name' => 'Acme'], "Required field 'partner_type' missing"],
            [['name' => 'Acme', 'partner_type' => ''], "Required field 'partner_type' missing"],
        ] as $case) {
            try {
                $repository->create($case[0]);
                $this->fail('RuntimeException expected');
            } catch (RuntimeException $e) {
                $this->assertSame($case[1], $e->getMessage());
            }
        }
    }

    public function testCrudSearchAndCounters(): void
    {
        $repository = new PdoPartnerRepository($this->sqlitePdo());

        $first = $repository->create(['name' => 'Acme', 'partner_type' => 'customer']);
        $this->assertSame(1, $first);
        $this->assertSame('Acme', $repository->read($first)['name']);
        $this->assertNull($repository->read(999));

        $second = $repository->create([
            'name' => 'Acme Supplies',
            'partner_type' => 'supplier',
            'occurrence_count' => 5,
            'last_matched_ts' => '2026-04-16 12:00:00',
        ]);
        $this->assertSame(2, $second);
        $this->assertSame('2026-04-16 12:00:00', $repository->read($second)['last_matched_ts']);

        $this->assertSame(2, $repository->count());
        $this->assertCount(2, $repository->findAll());
        $this->assertCount(2, $repository->findByName('Acme'));
        $this->assertCount(1, $repository->findByName('Acme', 'supplier'));
        $this->assertCount(0, $repository->findByName('Missing'));
        $this->assertCount(1, $repository->findByType('customer'));
        $this->assertCount(0, $repository->findByType('bank'));

        $this->assertFalse($repository->update($first, []));
        $this->assertFalse($repository->update($first, ['unknown' => 'value']));
        $this->assertTrue($repository->update($first, ['name' => 'Acme Updated', 'occurrence_count' => 9]));
        $this->assertSame('Acme Updated', $repository->read($first)['name']);
        $this->assertSame(9, (int) $repository->read($first)['occurrence_count']);
        $this->assertFalse($repository->update(999, ['name' => 'Nope']));

        $this->assertTrue($repository->incrementOccurrenceCount($first));
        $this->assertSame(10, (int) $repository->read($first)['occurrence_count']);
        $this->assertFalse($repository->incrementOccurrenceCount(999));

        $this->assertTrue($repository->updateLastMatched($first, '2026-05-01 01:02:03'));
        $this->assertSame('2026-05-01 01:02:03', $repository->read($first)['last_matched_ts']);
        $this->assertTrue($repository->updateLastMatched($first));
        $this->assertNotEmpty($repository->read($first)['last_matched_ts']);
        $this->assertFalse($repository->updateLastMatched(999));

        $this->assertTrue($repository->delete($first));
        $this->assertFalse($repository->delete($first));
        $this->assertSame(1, $repository->count());
    }

    public function testFindAllAndCountOnEmptyTable(): void
    {
        $repository = new PdoPartnerRepository($this->sqlitePdo());

        $this->assertSame([], $repository->findAll());
        $this->assertSame(0, $repository->count());
        $this->assertSame([], $repository->findByName('anything'));
        $this->assertSame([], $repository->findByType('customer'));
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
