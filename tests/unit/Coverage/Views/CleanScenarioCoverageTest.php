<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Views;

use Ksfraser\FaBankImport\Tests\Coverage\Support\CleanScenario;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/CleanScenario.php';

final class CleanScenarioCoverageTest extends TestCase
{
    public function testProviderFallbackBranches(): void
    {
        $runner = (new CleanScenario())->run('providers_fallback');

        $this->assertSame(0, $runner->getExitCode(), $runner->getOutput());
        $data = $runner->getJson();
        $this->assertIsArray($data, $runner->getOutput());
        $this->assertSame(2, $data['customer_count']);
        $this->assertSame(2, $data['branch_count']);
        $this->assertSame('Branch Two', $data['branch_name']);
        $this->assertSame(2, $data['supplier_count']);

        $runner->mergeCoverage($this);
    }

    public function testSupplierDetailsRowShapeBranches(): void
    {
        $runner = (new CleanScenario())->run('providers_supplier_details');

        $this->assertSame(0, $runner->getExitCode(), $runner->getOutput());
        $data = $runner->getJson();
        $this->assertIsArray($data, $runner->getOutput());
        $this->assertSame(2, $data['supplier_count']);

        $runner->mergeCoverage($this);
    }

    public function testQuickEntryConstantFallbacks(): void
    {
        $runner = (new CleanScenario())->run('providers_quickentry');

        $this->assertSame(0, $runner->getExitCode(), $runner->getOutput());
        $data = $runner->getJson();
        $this->assertIsArray($data, $runner->getOutput());
        $this->assertTrue($data['deposit_defined']);
        $this->assertTrue($data['payment_defined']);
        $this->assertFalse($data['same']);

        $runner->mergeCoverage($this);
    }

    public function testReconcileControllerHelpers(): void
    {
        $runner = (new CleanScenario())->run('reconcile_helpers');

        $this->assertSame(0, $runner->getExitCode(), $runner->getOutput());
        $data = $runner->getJson();
        $this->assertIsArray($data, $runner->getOutput());
        $this->assertSame(1, $data['transaction_count']);
        $this->assertSame(123.45, $data['null_balance']);
        $this->assertNull($data['empty_balance']);
        $this->assertNull($data['missing_balance']);
        $this->assertSame(2, $data['account_count']);

        $runner->mergeCoverage($this);
    }

    public function testLegacyModuleMenuView(): void
    {
        $runner = (new CleanScenario())->run('module_menu_legacy');

        $this->assertSame(0, $runner->getExitCode(), $runner->getOutput());
        $data = $runner->getJson();
        $this->assertIsArray($data, $runner->getOutput());
        $this->assertGreaterThan(0, $data['length']);
        $this->assertTrue($data['has_process']);
        $this->assertTrue($data['has_validate']);

        $runner->mergeCoverage($this);
    }

    public function testConfigRejectsMissingGlRow(): void
    {
        $runner = (new CleanScenario())->run('config_missing_gl_row');

        $this->assertSame(0, $runner->getExitCode(), $runner->getOutput());
        $data = $runner->getJson();
        $this->assertIsArray($data, $runner->getOutput());
        $this->assertTrue($data['threw']);

        $runner->mergeCoverage($this);
    }
}
