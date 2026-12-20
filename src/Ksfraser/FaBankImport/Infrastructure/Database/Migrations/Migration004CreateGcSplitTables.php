<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Infrastructure\Database\Migrations;

use PDO;
use PDOException;
use Ksfraser\FaBankImport\Infrastructure\Database\Migration;
use Ksfraser\FaBankImport\Infrastructure\Database\MigrationException;

/**
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
final class Migration004CreateGcSplitTables implements Migration
{
    private const GC_SPLITS_TABLE = '0_bi_gc_splits';
    private const GC_ACCOUNT_MAPPING_TABLE = '0_bi_gc_account_mapping';

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function name(): string
    {
        return '20261207_090000_create_gc_split_tables';
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function description(): string
    {
        return 'Create bi_gc_splits (split-level GnuCash staging) and bi_gc_account_mapping (GC account to FA GL mapping) tables';
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function up(PDO $pdo): void
    {
        try {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            $sqlite = $driver === 'sqlite';

            // bi_gc_splits: one row per GnuCash split, linked to duplicate_transaction
            $pdo->exec($sqlite
                ? 'CREATE TABLE IF NOT EXISTS `' . self::GC_SPLITS_TABLE . '` (
                    `gc_split_id` INTEGER PRIMARY KEY AUTOINCREMENT,
                    `transaction_code` VARCHAR(255) NOT NULL,
                    `line_no` INTEGER NOT NULL,
                    `total_lines` INTEGER NOT NULL,
                    `gc_account_code` VARCHAR(50) NULL,
                    `gc_account_name` VARCHAR(255) NULL,
                    `split_amount` DECIMAL(18,4) NOT NULL,
                    `split_dc` CHAR(1) NOT NULL,
                    `split_memo` TEXT NULL,
                    `is_bank_split` INTEGER NOT NULL DEFAULT 0,
                    `fa_gl_account` VARCHAR(50) NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                  )'
                : 'CREATE TABLE IF NOT EXISTS `' . self::GC_SPLITS_TABLE . '` (
                    `gc_split_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `transaction_code` VARCHAR(255) NOT NULL,
                    `line_no` INT UNSIGNED NOT NULL,
                    `total_lines` INT UNSIGNED NOT NULL,
                    `gc_account_code` VARCHAR(50) NULL,
                    `gc_account_name` VARCHAR(255) NULL,
                    `split_amount` DECIMAL(18,4) NOT NULL,
                    `split_dc` CHAR(1) NOT NULL,
                    `split_memo` TEXT NULL,
                    `is_bank_split` TINYINT(1) NOT NULL DEFAULT 0,
                    `fa_gl_account` VARCHAR(50) NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`gc_split_id`),
                    KEY `idx_gc_splits_txn` (`transaction_code`),
                    KEY `idx_gc_splits_fa_gl` (`fa_gl_account`)
                  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

            // bi_gc_account_mapping: GC account code -> FA GL account mapping
            $pdo->exec($sqlite
                ? 'CREATE TABLE IF NOT EXISTS `' . self::GC_ACCOUNT_MAPPING_TABLE . '` (
                    `mapping_id` INTEGER PRIMARY KEY AUTOINCREMENT,
                    `gc_account_code` VARCHAR(50) NOT NULL UNIQUE,
                    `fa_gl_account` VARCHAR(50) NOT NULL,
                    `auto_matched` INTEGER NOT NULL DEFAULT 0,
                    `description_match` TEXT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                  )'
                : 'CREATE TABLE IF NOT EXISTS `' . self::GC_ACCOUNT_MAPPING_TABLE . '` (
                    `mapping_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `gc_account_code` VARCHAR(50) NOT NULL,
                    `fa_gl_account` VARCHAR(50) NOT NULL,
                    `auto_matched` TINYINT(1) NOT NULL DEFAULT 0,
                    `description_match` TEXT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`mapping_id`),
                    UNIQUE KEY `uk_gc_account_code` (`gc_account_code`),
                    KEY `idx_gc_mapping_fa_gl` (`fa_gl_account`)
                  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        } catch (\Throwable $e) {
            throw new MigrationException(
                'Failed to create GC split tables: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function down(PDO $pdo): void
    {
        try {
            $pdo->exec('DROP TABLE IF EXISTS `' . self::GC_SPLITS_TABLE . '`');
            $pdo->exec('DROP TABLE IF EXISTS `' . self::GC_ACCOUNT_MAPPING_TABLE . '`');
        } catch (\Throwable $e) {
            throw new MigrationException(
                'Failed to drop GC split tables: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }
}
