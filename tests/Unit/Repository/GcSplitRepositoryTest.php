<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Repository;

use PDO;
use PHPUnit\Framework\TestCase;
use ksfraser\CommonDb\Adapter\PdoDbAdapter;
use Ksfraser\FaBankImport\Repositories\GcSplitRepository;

/**
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
final class GcSplitRepositoryTest extends TestCase
{
    private PDO $pdo;
    private GcSplitRepository $repo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $this->pdo->exec("
            CREATE TABLE bi_gc_account_mapping (
                mapping_id INTEGER PRIMARY KEY AUTOINCREMENT,
                gc_account_code VARCHAR(50) NOT NULL UNIQUE,
                fa_gl_account VARCHAR(50) NOT NULL,
                auto_matched TINYINT(1) NOT NULL DEFAULT 0,
                description_match TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        // Pass table names without '0_' prefix (SQLite doesn't allow numeric-prefixed tables)
        $this->repo = new GcSplitRepository(
            new PdoDbAdapter($this->pdo),
            'bi_gc_splits',
            'bi_gc_account_mapping'
        );
    }

    public function testSaveAndResolveGcAccountMapping(): void
    {
        // Initially no mapping
        $this->assertNull($this->repo->resolveFaGlAccount('1000'));

        // Save a mapping
        $this->repo->saveGcAccountMapping('1000', '1000', false, 'User selected');

        // Now resolved
        $this->assertSame('1000', $this->repo->resolveFaGlAccount('1000'));

        // Unmapped code returns null
        $this->assertNull($this->repo->resolveFaGlAccount('9999'));
    }

    public function testUpdateExistingGcAccountMapping(): void
    {
        $this->repo->saveGcAccountMapping('1000', '5000', false, 'First choice');
        $this->assertSame('5000', $this->repo->resolveFaGlAccount('1000'));

        // Update to a different GL account
        $this->repo->saveGcAccountMapping('1000', '6000', true, 'Auto-matched');
        $this->assertSame('6000', $this->repo->resolveFaGlAccount('1000'));
    }

    public function testResolveFaGlAccountsBatch(): void
    {
        $this->repo->saveGcAccountMapping('1000', '5000', false, null);
        $this->repo->saveGcAccountMapping('2000', '6000', false, null);
        // 3000 left unmapped

        $result = $this->repo->resolveFaGlAccounts(['1000', '2000', '3000']);

        $this->assertSame('5000', $result['1000']);
        $this->assertSame('6000', $result['2000']);
        $this->assertNull($result['3000']);
    }
}
