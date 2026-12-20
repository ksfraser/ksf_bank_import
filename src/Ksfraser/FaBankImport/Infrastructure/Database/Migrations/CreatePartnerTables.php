<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Infrastructure\Database\Migrations;

use PDO;
use Ksfraser\FaBankImport\Infrastructure\Database\Migration;
use Ksfraser\FaBankImport\Infrastructure\Database\MigrationException;

/**
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001

 * Initial Migration - Create Partner Tables
 * 
 * Creates the foundational table for partner data management using the
 * production legacy schema: one row per partner keyword.
 * 
 * @author Kevin Fraser
 * @since 2.2.0
 */
final class CreatePartnerTables implements Migration
{
    /** * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
*/
    public function name(): string
    {
        return '20260416_140000_create_partner_tables';
    }

    /** * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
*/
    public function description(): string
    {
        return 'Create bi_partners_data table for partner matching and training';
    }

    /** * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
*/
    public function up(PDO $pdo): void
    {
        try {
            $pdo->exec(<<<SQL
                CREATE TABLE IF NOT EXISTS `0_bi_partners_data` (
                    `partner_id` INTEGER,
                    `partner_detail_id` INTEGER,
                    `partner_type` INTEGER,
                    `data` VARCHAR(256),
                    CONSTRAINT `idx` UNIQUE(`partner_id`, `partner_detail_id`, `partner_type`)
                )
            SQL);
        } catch (\PDOException $e) {
            throw new MigrationException(
                "Failed to create bi_partners_data table: " . $e->getMessage()
            );
        }
    }

    /** * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-007 | BR-IMP-001 | UAT-IMP-001
*/
    public function down(PDO $pdo): void
    {
        try {
            $pdo->exec('DROP TABLE IF EXISTS `0_bi_partners_data`');
        } catch (\PDOException $e) {
            throw new MigrationException(
                "Failed to drop bi_partners_data table: " . $e->getMessage()
            );
        }
    }
}
