<?php
/**
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */

namespace Ksfraser\FaBankImport\Tests\Import\Parsers;

use PHPUnit\Framework\TestCase;

/**
 * GnuCash QXF parser tests using sanitized fixtures derived from real GnuCash data.
 *
 * Fixtures are trimmed/sanitized versions of real GnuCash export data
 * (vendor names anonymized to "MERCHANT N", addresses to "Anyville").
 * Real data files are NOT committed to the repo.
 */
class GnucashQxfParserTest extends TestCase
{
    private $parser;
    private $qxfFixture;

    protected function setUp(): void
    {
        require_once __DIR__ . '/../../../parser.php';
        require_once __DIR__ . '/../../../includes/banking.php';
        require_once __DIR__ . '/../../../includes/gnucash_qxf_parser.php';

        $this->parser = new \gnucash_qxf_parser();
        $this->qxfFixture = __DIR__ . '/../../fixtures/gnucash_qxf_sanitized.qxf';
    }

    public function testGetParserInfoReturnsConfig(): void
    {
        $info = \gnucash_qxf_parser::getParserInfo();
        $this->assertIsArray($info);
        $this->assertArrayHasKey('name', $info);
        $this->assertArrayHasKey('select', $info);
        $this->assertSame('GnuCash QXF format', $info['name']);
    }

    public function testParseSanitizedQxfReturnsStatements(): void
    {
        $content = file_get_contents($this->qxfFixture);
        $this->assertNotFalse($content);

        $statements = $this->parser->parse($content);
        $this->assertIsArray($statements);
        $this->assertCount(3, $statements);
    }

    public function testParseQxfTransactionAmounts(): void
    {
        $content = file_get_contents($this->qxfFixture);
        $statements = $this->parser->parse($content);

        $amounts = [];
        foreach ($statements as $smt) {
            foreach ($smt->transactions as $t) {
                $amounts[] = [
                    'dc' => $t->transactionDC,
                    'amount' => $t->transactionAmount,
                    'memo' => $t->memo,
                    'account' => $t->account,
                    'code' => $t->accountCode,
                ];
            }
        }

        $this->assertSame('C', $amounts[0]['dc']);
        $this->assertSame(85.0, $amounts[0]['amount']);
        $this->assertStringContainsString('GROCERY STORE', $amounts[0]['memo']);
        $this->assertSame('MERCHANT 2 Credit Card', $amounts[0]['account']);
        $this->assertSame('2000', $amounts[0]['code']);

        $this->assertSame('C', $amounts[1]['dc']);
        $this->assertSame(62.5, $amounts[1]['amount']);
        $this->assertStringContainsString('GAS STATION', $amounts[1]['memo']);

        $this->assertSame('C', $amounts[2]['dc']);
        $this->assertSame(3500.0, $amounts[2]['amount']);
        $this->assertStringContainsString('PAYROLL DEPOSIT', $amounts[2]['memo']);
        $this->assertSame('MERCHANT 1 Checking', $amounts[2]['account']);
        $this->assertSame('1000', $amounts[2]['code']);
    }

    public function testParseQxfMemoIncludesSplitMemos(): void
    {
        $content = file_get_contents($this->qxfFixture);
        $statements = $this->parser->parse($content);

        $groceries = null;
        foreach ($statements as $smt) {
            foreach ($smt->transactions as $t) {
                if (strpos($t->memo, 'GROCERY STORE') !== false) {
                    $groceries = $t;
                    break 2;
                }
            }
        }

        $this->assertNotNull($groceries);
        $this->assertStringContainsString('Groceries', $groceries->memo);
        $this->assertStringContainsString('Payment from checking', $groceries->memo);
    }

    public function testParseEmptyContentReturnsEmptyArray(): void
    {
        $statements = $this->parser->parse('');
        $this->assertSame([], $statements);
    }

    public function testParseInvalidXmlReturnsEmptyArray(): void
    {
        $previous = set_error_handler(function () { /* suppress parser warning */ });
        $statements = $this->parser->parse('not valid xml');
        restore_error_handler();
        $this->assertSame([], $statements);
    }
}
