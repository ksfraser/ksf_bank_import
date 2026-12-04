<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Database\Migrations;

use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Infrastructure\Database\MigrationException;
use Ksfraser\FaBankImport\Infrastructure\Database\Migrations\Migration003CreatePostingAuditTables;

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class PostingAuditMigrationTest extends TestCase
{
    /** @var PDO */
    private $pdo;

    /** @var Migration003CreatePostingAuditTables */
    private $migration;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE `0_bi_transactions` (
                `id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `transactionCode` VARCHAR(255)
            )'
        );

        $this->migration = new Migration003CreatePostingAuditTables();
    }

    public function testMetadata(): void
    {
        $this->assertSame('20261201_090000_create_posting_audit_tables', $this->migration->name());
        $this->assertStringContainsString('posting', strtolower($this->migration->description()));
    }

    public function testUpCreatesPostingSchema(): void
    {
        $this->migration->up($this->pdo);

        $this->assertTrue($this->tableExists('0_bi_transactions_rejected_archive'));
        $this->assertTrue($this->tableExists('0_bi_posting_audit_log'));
        $this->assertTrue($this->tableExists('0_bi_posting_status'));

        $columns = $this->columns('0_bi_transactions');
        $this->assertContains('source', $columns);
        $this->assertContains('duplicate_id', $columns);
        $this->assertContains('decision_status', $columns);

        $this->assertTrue($this->indexExists('idx_bi_transactions_source'));
        $this->assertTrue($this->indexExists('idx_bi_transactions_duplicate_id'));
        $this->assertTrue($this->indexExists('idx_bi_transactions_decision_status'));
        $this->assertTrue($this->indexExists('idx_archive_status'));
        $this->assertTrue($this->indexExists('idx_archive_archived_at'));
        $this->assertTrue($this->indexExists('idx_posting_audit_duplicate_id'));
        $this->assertTrue($this->indexExists('idx_posting_audit_status'));
        $this->assertTrue($this->indexExists('idx_posting_audit_posted_at'));
        $this->assertTrue($this->indexExists('idx_posting_status_status'));
        $this->assertTrue($this->indexExists('idx_posting_status_last_retry_at'));
    }

    public function testUpIsIdempotent(): void
    {
        $this->migration->up($this->pdo);
        $this->migration->up($this->pdo);

        $this->assertTrue($this->tableExists('0_bi_posting_audit_log'));
        $this->assertContains('source', $this->columns('0_bi_transactions'));
    }

    public function testDownRemovesPostingSchema(): void
    {
        $this->migration->up($this->pdo);
        $this->migration->down($this->pdo);

        $this->assertFalse($this->tableExists('0_bi_transactions_rejected_archive'));
        $this->assertFalse($this->tableExists('0_bi_posting_audit_log'));
        $this->assertFalse($this->tableExists('0_bi_posting_status'));

        $columns = $this->columns('0_bi_transactions');
        $this->assertNotContains('source', $columns);
        $this->assertNotContains('duplicate_id', $columns);
        $this->assertNotContains('decision_status', $columns);
    }

    public function testDownIsIdempotentWhenObjectsAreMissing(): void
    {
        $this->migration->down($this->pdo);
        $this->migration->down($this->pdo);

        $this->assertFalse($this->tableExists('0_bi_posting_status'));
    }

    public function testUpUsesMysqlDdlForMysqlDriver(): void
    {
        $statements = [];
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('mysql');
        $pdo->method('exec')->willReturnCallback(function (string $sql) use (&$statements): int {
            $statements[] = $sql;

            return 0;
        });

        $this->migration->up($pdo);

        $combined = implode("\n", $statements);
        $this->assertStringContainsString('AUTO_INCREMENT', $combined);
        $this->assertStringContainsString('ENGINE=InnoDB', $combined);
        $this->assertStringContainsString('ON UPDATE CURRENT_TIMESTAMP', $combined);
    }

    public function testUpIgnoresMysqlDuplicateColumnAndIndexCodes(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('mysql');
        $pdo->method('exec')->willReturnCallback(function (string $sql): int {
            if (strpos($sql, 'ADD COLUMN') !== false) {
                $e = new PDOException('Duplicate column name');
                $e->errorInfo = ['HY000', 1060, 'Duplicate column name'];
                throw $e;
            }

            if (strpos($sql, 'CREATE INDEX') !== false) {
                $e = new PDOException('Duplicate key name');
                $e->errorInfo = ['HY000', 1061, 'Duplicate key name'];
                throw $e;
            }

            return 0;
        });

        $this->migration->up($pdo);

        $this->assertTrue(true);
    }

    public function testUpRethrowsUnexpectedColumnFailure(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('sqlite');
        $pdo->method('exec')->willReturnCallback(function (string $sql): int {
            if (strpos($sql, 'ADD COLUMN') !== false) {
                throw new PDOException('permission denied');
            }

            return 0;
        });

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('Failed to create posting audit tables');

        $this->migration->up($pdo);
    }

    public function testUpRethrowsUnexpectedIndexFailure(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('sqlite');
        $pdo->method('exec')->willReturnCallback(function (string $sql): int {
            if (strpos($sql, 'CREATE INDEX') !== false) {
                throw new PDOException('permission denied');
            }

            return 0;
        });

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('Failed to create posting audit tables');

        $this->migration->up($pdo);
    }

    public function testDownUsesMysqlIndexDropSyntaxAndIgnoresMissingIndexes(): void
    {
        $statements = [];
        $pdo = $this->createMock(PDO::class);
        $pdo->method('getAttribute')->willReturn('mysql');
        $pdo->method('exec')->willReturnCallback(function (string $sql) use (&$statements): int {
            $statements[] = $sql;

            if (strpos($sql, 'DROP INDEX') !== false) {
                $e = new PDOException('Can\'t DROP index; check that it exists');
                $e->errorInfo = ['42000', 1091, 'Can\'t DROP index; check that it exists'];
                throw $e;
            }

            return 0;
        });

        $this->migration->down($pdo);

        $combined = implode("\n", $statements);
        $this->assertStringContainsString('ALTER TABLE `0_bi_transactions` DROP INDEX', $combined);
    }

    public function testDownRethrowsUnexpectedDropFailure(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('exec')->willReturnCallback(function (string $sql): int {
            if (strpos($sql, 'DROP COLUMN') !== false) {
                throw new PDOException('permission denied');
            }

            return 0;
        });

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('Failed to drop posting audit tables');

        $this->migration->down($pdo);
    }

    public function testDownRethrowsUnexpectedIndexDropFailure(): void
    {
        $pdo = $this->createMock(PDO::class);
        $pdo->method('exec')->willReturnCallback(function (string $sql): int {
            if (strpos($sql, 'DROP INDEX') !== false) {
                throw new PDOException('permission denied');
            }

            return 0;
        });

        $this->expectException(MigrationException::class);
        $this->expectExceptionMessage('Failed to drop posting audit tables');

        $this->migration->down($pdo);
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name = ?");
        $stmt->execute([$table]);

        return $stmt->fetchColumn() !== false;
    }

    private function indexExists(string $index): bool
    {
        $stmt = $this->pdo->prepare("SELECT name FROM sqlite_master WHERE type='index' AND name = ?");
        $stmt->execute([$index]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * @return array<int,string>
     */
    private function columns(string $table): array
    {
        $result = $this->pdo->query('PRAGMA table_info(`' . $table . '`)');

        return array_column($result->fetchAll(PDO::FETCH_ASSOC), 'name');
    }
}
