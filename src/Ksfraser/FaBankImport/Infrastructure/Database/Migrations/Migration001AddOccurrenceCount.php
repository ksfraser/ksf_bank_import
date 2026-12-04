<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Infrastructure\Database\Migrations;

use Ksfraser\FaBankImport\Infrastructure\Database\Migration;

/**
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001

 * Migration 001: Add occurrence_count to bi_partners_data
 * 
 * Adds occurrence_count to track keyword frequency and replaces the legacy
 * partner-level unique key with a keyword-level key so a partner can have
 * multiple keyword rows.
 */
final class Migration001AddOccurrenceCount implements Migration
{
    private const TABLE_PREFIX = '0_';
    private const TABLE = self::TABLE_PREFIX . 'bi_partners_data';

    /** * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
*/
    public function name(): string
    {
        return '20260416_140000_add_occurrence_count';
    }

    /** * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
*/
    public function version(): string
    {
        return '001';
    }

    /** * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
*/
    public function description(): string
    {
        return 'Add occurrence_count to bi_partners_data for frequency-based scoring';
    }

    /** * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
*/
    public function up(\PDO $pdo): void
    {
        $pdo->exec("
            ALTER TABLE `" . self::TABLE . "` 
            ADD COLUMN `occurrence_count` INTEGER DEFAULT 1 AFTER `data`
        ");

        $pdo->exec("
            UPDATE `" . self::TABLE . "` SET `occurrence_count` = 1 WHERE `occurrence_count` IS NULL
        ");

        $pdo->exec("
            ALTER TABLE `" . self::TABLE . "` 
            DROP INDEX IF EXISTS `idx`
        ");

        $pdo->exec("
            ALTER TABLE `" . self::TABLE . "` 
            ADD CONSTRAINT `idx_partner_keyword` UNIQUE(
                `partner_id`,
                `partner_detail_id`,
                `partner_type`,
                `data`
            )
        ");

        $pdo->exec("
            ALTER TABLE `" . self::TABLE . "` 
            ADD INDEX `idx_partner_type_data` (`partner_type`, `data`)
        ");

        $pdo->exec("
            ALTER TABLE `" . self::TABLE . "` 
            ADD INDEX `idx_occurrence_count` (`occurrence_count` DESC)
        ");
    }

    /** * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
*/
    public function down(\PDO $pdo): void
    {
        $pdo->exec("
            ALTER TABLE `" . self::TABLE . "` 
            DROP INDEX IF EXISTS `idx_occurrence_count`,
            DROP INDEX IF EXISTS `idx_partner_type_data`,
            DROP INDEX IF EXISTS `idx_partner_keyword`
        ");

        $pdo->exec("
            ALTER TABLE `" . self::TABLE . "` 
            ADD CONSTRAINT `idx` UNIQUE(
                `partner_id`,
                `partner_detail_id`,
                `partner_type`
            )
        ");

        $pdo->exec("
            ALTER TABLE `" . self::TABLE . "` 
            DROP COLUMN IF EXISTS `occurrence_count`
        ");
    }
}
