<?php

declare(strict_types=1);

namespace Tests\Ksfraser\FaBankImport\Database\Migrations;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Infrastructure\Database\Migrations\CreatePartnerTables;
use PDO;

/**
 * Tests for CreatePartnerTables Migration
 * 
 * Verifies the initial migration creates the production legacy partner table.
 * 
 * @author Kevin Fraser
 * @since 2.2.0
 */
class CreatePartnerTablesTest extends TestCase
{
    private PDO $pdo;
    private CreatePartnerTables $migration;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->migration = new CreatePartnerTables();
    }

    public function testMigrationHasName(): void
    {
        $this->assertEquals('20260416_140000_create_partner_tables', $this->migration->name());
    }

    public function testMigrationHasDescription(): void
    {
        $this->assertNotEmpty($this->migration->description());
        $this->assertStringContainsString('partner', strtolower($this->migration->description()));
    }

    public function testUpCreatesPartnerTable(): void
    {
        $this->migration->up($this->pdo);

        $result = $this->pdo->query(
            "SELECT name FROM sqlite_master WHERE type='table' AND name='0_bi_partners_data'"
        );

        $this->assertNotFalse($result->fetch());
    }

    public function testTableHasProductionColumns(): void
    {
        $this->migration->up($this->pdo);

        $result = $this->pdo->query("PRAGMA table_info(`0_bi_partners_data`)");
        $columns = $result->fetchAll(PDO::FETCH_ASSOC);

        $columnNames = array_column($columns, 'name');

        $expectedColumns = ['partner_id', 'partner_detail_id', 'partner_type', 'data'];

        foreach ($expectedColumns as $column) {
            $this->assertContains($column, $columnNames);
        }

        $this->assertNotContains('id', $columnNames);
        $this->assertNotContains('name', $columnNames);
        $this->assertNotContains('occurrence_count', $columnNames);
        $this->assertNotContains('last_matched_ts', $columnNames);
    }

    public function testLegacyUniqueConstraintRejectsSecondKeywordForSamePartner(): void
    {
        $this->migration->up($this->pdo);

        $stmt = $this->pdo->prepare(
            "INSERT INTO `0_bi_partners_data` (partner_id, partner_detail_id, partner_type, data) VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([10, 0, 1, 'shoppers']);

        $this->expectException(\PDOException::class);

        $stmt->execute([10, 0, 1, 'drug']);
    }

    public function testCanInsertAndRetrieveKeywordRow(): void
    {
        $this->migration->up($this->pdo);

        $stmt = $this->pdo->prepare(
            "INSERT INTO `0_bi_partners_data` (partner_id, partner_detail_id, partner_type, data) VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([10, 0, 1, 'shoppers']);

        $result = $this->pdo->query(
            "SELECT * FROM `0_bi_partners_data` WHERE partner_id = 10"
        );
        $row = $result->fetch(PDO::FETCH_ASSOC);

        $this->assertEquals(10, $row['partner_id']);
        $this->assertEquals(0, $row['partner_detail_id']);
        $this->assertEquals(1, $row['partner_type']);
        $this->assertEquals('shoppers', $row['data']);
    }

    public function testDownDropsPartnerTable(): void
    {
        $this->migration->up($this->pdo);

        $result = $this->pdo->query(
            "SELECT name FROM sqlite_master WHERE type='table' AND name='0_bi_partners_data'"
        );
        $rowExists = $result->fetch() !== false;
        $result = null;

        $this->assertTrue($rowExists);

        $this->migration->down($this->pdo);

        $result = $this->pdo->query(
            "SELECT name FROM sqlite_master WHERE type='table' AND name='0_bi_partners_data'"
        );
        $rowExists = $result->fetch() !== false;
        $this->assertFalse($rowExists);
    }

    public function testUpIsIdempotent(): void
    {
        $this->migration->up($this->pdo);
        $this->migration->up($this->pdo);

        $result = $this->pdo->query(
            "SELECT name FROM sqlite_master WHERE type='table' AND name='0_bi_partners_data'"
        );
        $this->assertNotFalse($result->fetch());
    }
}
