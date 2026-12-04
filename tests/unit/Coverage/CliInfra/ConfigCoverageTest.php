<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra;

use Ksfraser\FaBankImport\Config\BankImportConfig;
use PHPUnit\Framework\TestCase;

class ConfigCoverageTest extends TestCase
{
    /** @var array */
    private $prefsBackup = [];

    /** @var array */
    private $chartBackup = [];

    /** @var mixed */
    private $dbBackup;

    /** @var bool */
    private $hadDb = false;

    protected function setUp(): void
    {
        $this->prefsBackup = $GLOBALS['__fa_company_prefs'] ?? [];
        $this->chartBackup = $GLOBALS['__fa_chart_accounts'] ?? [];
        $this->hadDb = array_key_exists('db', $GLOBALS);
        $this->dbBackup = $GLOBALS['db'] ?? null;

        $GLOBALS['__fa_company_prefs'] = [];
        $GLOBALS['__fa_chart_accounts'] = [];
        $GLOBALS['db'] = new \stdClass();
    }

    protected function tearDown(): void
    {
        $GLOBALS['__fa_company_prefs'] = $this->prefsBackup;
        $GLOBALS['__fa_chart_accounts'] = $this->chartBackup;
        if ($this->hadDb) {
            $GLOBALS['db'] = $this->dbBackup;
        } else {
            unset($GLOBALS['db']);
        }
    }

    public function testScoringTypeWeightValidationAndSuccess(): void
    {
        try {
            BankImportConfig::setScoringTypeWeight(0);
            $this->fail('InvalidArgumentException expected');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Scoring weight must be greater than 0', $e->getMessage());
        }

        BankImportConfig::setScoringTypeWeight(2.5);
        $this->assertSame(2.5, BankImportConfig::getScoringTypeWeight());
        $this->assertSame('2.5', $GLOBALS['__fa_company_prefs']['bank_import_scoring_type_weight'] ?? null);
    }

    public function testSetScoringWeightsValidatesEachAndSucceeds(): void
    {
        foreach ([
            [[0, 1, 1], 'Recency weight must be positive'],
            [[1, 0, 1], 'Amount weight must be positive'],
            [[1, 1, 0], 'Type weight must be positive'],
        ] as $case) {
            try {
                BankImportConfig::setScoringWeights($case[0][0], $case[0][1], $case[0][2]);
                $this->fail('InvalidArgumentException expected');
            } catch (\InvalidArgumentException $e) {
                $this->assertSame($case[1], $e->getMessage());
            }
        }

        BankImportConfig::setScoringWeights(1.5, 2.5, 3.5);
        $this->assertSame(['recency' => 1.5, 'amount' => 2.5, 'type' => 3.5], BankImportConfig::getScoringWeights());
    }

    public function testTransactionReferenceAccountUsesLiveChartOfAccounts(): void
    {
        $GLOBALS['__fa_chart_accounts'] = ['2100'];
        BankImportConfig::setTransRefAccount('2100');
        $this->assertSame('2100', BankImportConfig::getTransRefAccount());

        try {
            BankImportConfig::setTransRefAccount('9999');
            $this->fail('InvalidArgumentException expected');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString("GL account '9999' does not exist", $e->getMessage());
        }
    }

    public function testLoggingAccountAndSettingsHelpers(): void
    {
        $this->assertTrue(BankImportConfig::getTransRefLoggingEnabled());

        $GLOBALS['__fa_company_prefs']['bank_import_trans_ref_logging'] = '';
        $this->assertTrue(BankImportConfig::getTransRefLoggingEnabled());

        BankImportConfig::setTransRefLoggingEnabled(false);
        $this->assertFalse(BankImportConfig::getTransRefLoggingEnabled());

        $this->assertSame('0000', BankImportConfig::getTransRefAccount());
        $GLOBALS['__fa_company_prefs']['bank_import_trans_ref_account'] = '2100';
        $this->assertSame('2100', BankImportConfig::getTransRefAccount());

        $settings = BankImportConfig::getAllSettings();
        $this->assertFalse($settings['trans_ref_logging_enabled']);
        $this->assertSame('2100', $settings['trans_ref_account']);

        try {
            BankImportConfig::setScoringRecencyWeight(0);
            $this->fail('InvalidArgumentException expected');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Scoring weight must be greater than 0', $e->getMessage());
        }

        try {
            BankImportConfig::setScoringAmountWeight(-1);
            $this->fail('InvalidArgumentException expected');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Scoring weight must be greater than 0', $e->getMessage());
        }

        BankImportConfig::setScoringRecencyWeight(1.25);
        BankImportConfig::setScoringAmountWeight(1.5);
        $this->assertSame(1.25, BankImportConfig::getScoringRecencyWeight());
        $this->assertSame(1.5, BankImportConfig::getScoringAmountWeight());

        BankImportConfig::resetToDefaults();
        $this->assertTrue(BankImportConfig::getTransRefLoggingEnabled());
        $this->assertSame('0000', BankImportConfig::getTransRefAccount());
        $this->assertSame(['recency' => 1.0, 'amount' => 1.0, 'type' => 1.0], BankImportConfig::getScoringWeights());
    }

    public function testTransactionAccountIsAcceptedOutsideFrontAccounting(): void
    {
        unset($GLOBALS['db']);

        BankImportConfig::setTransRefAccount('1234');

        $this->assertSame('1234', BankImportConfig::getTransRefAccount());
    }

    public function testAdminRoutesConfiguration(): void
    {
        $routes = require __DIR__ . '/../../../../src/Ksfraser/FaBankImport/Config/admin_routes.php';

        $this->assertIsArray($routes);
        $this->assertArrayHasKey('admin/dashboard', $routes);
        $this->assertSame('AdminController', $routes['admin/dashboard']['controller']);
        $this->assertSame(['auth', 'admin'], $routes['admin/dashboard']['middleware']);
        $this->assertCount(5, $routes);
    }

    public function testMonitoringConfiguration(): void
    {
        $config = require __DIR__ . '/../../../../src/Ksfraser/FaBankImport/Config/monitoring.php';

        $this->assertIsArray($config);
        $this->assertTrue($config['monitoring']['enabled']);
        $this->assertSame(30, $config['logging']['retention_days']);
        $this->assertSame(2.0, $config['monitoring']['anomaly_threshold']);
        $this->assertSame('[Bank Import Monitor]', $config['alerts']['email']['subject_prefix']);
    }
}
