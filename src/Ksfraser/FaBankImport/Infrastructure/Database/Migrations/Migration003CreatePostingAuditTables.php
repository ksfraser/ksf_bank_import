<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Infrastructure\Database\Migrations;

use PDO;
use PDOException;
use Ksfraser\FaBankImport\Infrastructure\Database\Migration;
use Ksfraser\FaBankImport\Infrastructure\Database\MigrationException;

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class Migration003CreatePostingAuditTables implements Migration
{
    private const TRANSACTIONS_TABLE = '0_bi_transactions';
    private const ARCHIVE_TABLE = '0_bi_transactions_rejected_archive';
    private const POSTING_AUDIT_TABLE = '0_bi_posting_audit_log';
    private const POSTING_STATUS_TABLE = '0_bi_posting_status';

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function name(): string
    {
        return '20261201_090000_create_posting_audit_tables';
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function description(): string
    {
        return 'Create posting archive, audit and status tables plus posting columns on bi_transactions';
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function up(PDO $pdo): void
    {
        try {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

            $this->createTables($pdo, $driver);

            $this->addColumnIfMissing($pdo, self::TRANSACTIONS_TABLE, 'source', 'VARCHAR(50) NULL');
            $this->addColumnIfMissing($pdo, self::TRANSACTIONS_TABLE, 'duplicate_id', 'BIGINT UNSIGNED NULL');
            $this->addColumnIfMissing($pdo, self::TRANSACTIONS_TABLE, 'decision_status', 'VARCHAR(20) NULL');

            $this->createIndexIfMissing($pdo, 'idx_bi_transactions_source', self::TRANSACTIONS_TABLE, 'source');
            $this->createIndexIfMissing($pdo, 'idx_bi_transactions_duplicate_id', self::TRANSACTIONS_TABLE, 'duplicate_id');
            $this->createIndexIfMissing($pdo, 'idx_bi_transactions_decision_status', self::TRANSACTIONS_TABLE, 'decision_status');
            $this->createIndexIfMissing($pdo, 'idx_archive_status', self::ARCHIVE_TABLE, 'status');
            $this->createIndexIfMissing($pdo, 'idx_archive_archived_at', self::ARCHIVE_TABLE, 'archived_at');
            $this->createIndexIfMissing($pdo, 'idx_posting_audit_duplicate_id', self::POSTING_AUDIT_TABLE, 'duplicate_id');
            $this->createIndexIfMissing($pdo, 'idx_posting_audit_status', self::POSTING_AUDIT_TABLE, 'posting_status');
            $this->createIndexIfMissing($pdo, 'idx_posting_audit_posted_at', self::POSTING_AUDIT_TABLE, 'posted_at');
            $this->createIndexIfMissing($pdo, 'idx_posting_status_status', self::POSTING_STATUS_TABLE, 'posting_status');
            $this->createIndexIfMissing($pdo, 'idx_posting_status_last_retry_at', self::POSTING_STATUS_TABLE, 'last_retry_at');
        } catch (\Throwable $e) {
            throw new MigrationException(
                'Failed to create posting audit tables: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function down(PDO $pdo): void
    {
        try {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

            $this->dropIndexIfExists($pdo, $driver, self::TRANSACTIONS_TABLE, 'idx_bi_transactions_source');
            $this->dropIndexIfExists($pdo, $driver, self::TRANSACTIONS_TABLE, 'idx_bi_transactions_duplicate_id');
            $this->dropIndexIfExists($pdo, $driver, self::TRANSACTIONS_TABLE, 'idx_bi_transactions_decision_status');

            $this->dropColumnIfExists($pdo, self::TRANSACTIONS_TABLE, 'source');
            $this->dropColumnIfExists($pdo, self::TRANSACTIONS_TABLE, 'duplicate_id');
            $this->dropColumnIfExists($pdo, self::TRANSACTIONS_TABLE, 'decision_status');

            $pdo->exec('DROP TABLE IF EXISTS `' . self::POSTING_STATUS_TABLE . '`');
            $pdo->exec('DROP TABLE IF EXISTS `' . self::POSTING_AUDIT_TABLE . '`');
            $pdo->exec('DROP TABLE IF EXISTS `' . self::ARCHIVE_TABLE . '`');
        } catch (\Throwable $e) {
            throw new MigrationException(
                'Failed to drop posting audit tables: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function createTables(PDO $pdo, string $driver): void
    {
        $sqlite = $driver === 'sqlite';

        $pdo->exec($sqlite
            ? 'CREATE TABLE IF NOT EXISTS `' . self::ARCHIVE_TABLE . '` (
                `archive_id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `duplicate_id` INTEGER NOT NULL UNIQUE,
                `transaction_code` VARCHAR(255) NOT NULL,
                `status` VARCHAR(20) NOT NULL,
                `reason` TEXT NULL,
                `notes` TEXT NULL,
                `snapshot_json` TEXT NULL,
                `archived_by` VARCHAR(255) NOT NULL,
                `archived_at` DATETIME NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )'
            : 'CREATE TABLE IF NOT EXISTS `' . self::ARCHIVE_TABLE . '` (
                `archive_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `duplicate_id` BIGINT UNSIGNED NOT NULL,
                `transaction_code` VARCHAR(255) NOT NULL,
                `status` VARCHAR(20) NOT NULL,
                `reason` TEXT NULL,
                `notes` TEXT NULL,
                `snapshot_json` LONGTEXT NULL,
                `archived_by` VARCHAR(255) NOT NULL,
                `archived_at` DATETIME NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`archive_id`),
                UNIQUE KEY `uk_archive_duplicate` (`duplicate_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        $pdo->exec($sqlite
            ? 'CREATE TABLE IF NOT EXISTS `' . self::POSTING_AUDIT_TABLE . '` (
                `audit_id` INTEGER PRIMARY KEY AUTOINCREMENT,
                `duplicate_id` INTEGER NOT NULL,
                `transaction_code` VARCHAR(255) NOT NULL,
                `main_transaction_id` INTEGER NULL,
                `posting_status` VARCHAR(20) NOT NULL,
                `actor` VARCHAR(255) NOT NULL,
                `message` TEXT NULL,
                `retry_count` INTEGER NOT NULL DEFAULT 0,
                `posted_at` DATETIME NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )'
            : 'CREATE TABLE IF NOT EXISTS `' . self::POSTING_AUDIT_TABLE . '` (
                `audit_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `duplicate_id` BIGINT UNSIGNED NOT NULL,
                `transaction_code` VARCHAR(255) NOT NULL,
                `main_transaction_id` BIGINT UNSIGNED NULL,
                `posting_status` VARCHAR(20) NOT NULL,
                `actor` VARCHAR(255) NOT NULL,
                `message` TEXT NULL,
                `retry_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `posted_at` DATETIME NOT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`audit_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        $pdo->exec($sqlite
            ? 'CREATE TABLE IF NOT EXISTS `' . self::POSTING_STATUS_TABLE . '` (
                `duplicate_id` INTEGER PRIMARY KEY,
                `posting_status` VARCHAR(20) NOT NULL DEFAULT \'PENDING\',
                `retry_count` INTEGER NOT NULL DEFAULT 0,
                `last_retry_at` DATETIME NULL,
                `last_error` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )'
            : 'CREATE TABLE IF NOT EXISTS `' . self::POSTING_STATUS_TABLE . '` (
                `duplicate_id` BIGINT UNSIGNED NOT NULL,
                `posting_status` VARCHAR(20) NOT NULL DEFAULT \'PENDING\',
                `retry_count` INT UNSIGNED NOT NULL DEFAULT 0,
                `last_retry_at` DATETIME NULL,
                `last_error` TEXT NULL,
                `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`duplicate_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition): void
    {
        try {
            $pdo->exec('ALTER TABLE `' . $table . '` ADD COLUMN `' . $column . '` ' . $definition);
        } catch (PDOException $e) {
            if ($this->isDuplicateColumn($e)) {
                return;
            }

            throw $e;
        }
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function createIndexIfMissing(PDO $pdo, string $index, string $table, string $column): void
    {
        try {
            $pdo->exec('CREATE INDEX `' . $index . '` ON `' . $table . '` (`' . $column . '`)');
        } catch (PDOException $e) {
            if ($this->isDuplicateIndex($e)) {
                return;
            }

            throw $e;
        }
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function dropIndexIfExists(PDO $pdo, string $driver, string $table, string $index): void
    {
        $sql = $driver === 'mysql'
            ? 'ALTER TABLE `' . $table . '` DROP INDEX `' . $index . '`'
            : 'DROP INDEX `' . $index . '`';

        try {
            $pdo->exec($sql);
        } catch (PDOException $e) {
            if ($this->isMissingIndex($e)) {
                return;
            }

            throw $e;
        }
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function dropColumnIfExists(PDO $pdo, string $table, string $column): void
    {
        try {
            $pdo->exec('ALTER TABLE `' . $table . '` DROP COLUMN `' . $column . '`');
        } catch (PDOException $e) {
            if ($this->isMissingColumn($e)) {
                return;
            }

            throw $e;
        }
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function isDuplicateColumn(PDOException $e): bool
    {
        $code = (int) ($e->errorInfo[1] ?? 0);

        return $code === 1060 || stripos($e->getMessage(), 'duplicate column') !== false;
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function isDuplicateIndex(PDOException $e): bool
    {
        $code = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return $code === 1061
            || strpos($message, 'already exists') !== false
            || strpos($message, 'duplicate key name') !== false;
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function isMissingIndex(PDOException $e): bool
    {
        $code = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return in_array($code, [1091, 1146], true)
            || strpos($message, 'no such index') !== false
            || strpos($message, 'no such table') !== false;
    }

    /**
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function isMissingColumn(PDOException $e): bool
    {
        $code = (int) ($e->errorInfo[1] ?? 0);
        $message = strtolower($e->getMessage());

        return in_array($code, [1091, 1146], true)
            || strpos($message, 'no such column') !== false
            || strpos($message, 'no such table') !== false
            || strpos($message, "can't drop") !== false;
    }
}
