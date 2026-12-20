<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Views;

use Ksfraser\FaBankImport\Views\ImportUploadForm;
use Ksfraser\FaBankImport\Views\Parsers;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../../src/Ksfraser/FaBankImport/Views/ImportUploadForm.php';

final class ImportUploadFormCoverageTest extends TestCase
{
    /** @var string */
    private $root;

    /** @var mixed */
    private $previousRoot;

    protected function setUp(): void
    {
        global $path_to_root;

        $this->previousRoot = $path_to_root;
        $this->root = sys_get_temp_dir() . '/ksf_import_form_' . uniqid('', true);
        $includes = $this->root . '/modules/bank_import/includes';
        mkdir($includes, 0777, true);

        foreach ([
            'parser.php',
            'ro_wmmc_csv_parser.php',
            'ro_manulife_csv_parser.php',
            'ro_rbc_csv_parser.php',
            'qfx_parser.php',
        ] as $file) {
            file_put_contents($includes . '/' . $file, "<?php\n");
        }

        $path_to_root = $this->root;
    }

    protected function tearDown(): void
    {
        global $path_to_root;

        $path_to_root = $this->previousRoot;
        unset($_POST['parser']);

        $includes = $this->root . '/modules/bank_import/includes';
        foreach (glob($includes . '/*.php') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($includes);
        @rmdir($this->root . '/modules/bank_import');
        @rmdir($this->root . '/modules');
        @rmdir($this->root);
    }

    public function testParserListIsReturned(): void
    {
        $parsers = Parsers::getParsers();

        $this->assertArrayHasKey('QFX', $parsers);
        $this->assertArrayHasKey('ro_wmmc_csv', $parsers);
        $this->assertSame('QFX/OFX/Quickbooks (QBO) format', $parsers['QFX']['name']);
        $this->assertSame(
            ['QFX' => 'QFX/OFX/Quickbooks (QBO) format', 'ro_wmmc_csv' => 'WMMC, CSV format', 'ro_manulife_csv' => 'Manulife Bank, CSV format', 'ro_rbc_csv' => 'RBC Royal Bank, CSV format'],
            Parsers::getParserArray($parsers)
        );
        $this->assertSame(Parsers::getParserArray(Parsers::getParsers()), Parsers::getParserArray(null));
    }

    public function testFormWithoutParserDoesNotRenderBankAccountSelector(): void
    {
        $html = $this->captureForm();

        $this->assertStringContainsString('Format:', $html);
        $this->assertStringNotContainsString('bank_account', $html);
    }

    public function testOptionalBankAccountParserRendersSpecialOption(): void
    {
        $_POST['parser'] = 'QFX';

        $html = $this->captureForm();

        $this->assertStringContainsString('optional', $html);
        $this->assertStringContainsString("name='bank_account'", $html);
    }

    public function testRequiredBankAccountParserRendersNormalRow(): void
    {
        $_POST['parser'] = 'ro_wmmc_csv';

        $html = $this->captureForm();

        $this->assertStringNotContainsString('optional', $html);
    }

    private function captureForm(): string
    {
        ob_start();
        ImportUploadForm::getImportUploadForm();
        return (string) ob_get_clean();
    }
}
