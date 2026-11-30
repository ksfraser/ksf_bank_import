<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Views;

use Ksfraser\FaBankImport\Views\AllocatableInvoicesTable;
use PHPUnit\Framework\TestCase;

final class AllocatableInvoicesTableCoverageTest extends TestCase
{
    public function testEmptyTableRendersAnEmptyFragment(): void
    {
        $table = new AllocatableInvoicesTable();

        $this->assertSame('', $table->getHtml());

        ob_start();
        $table->toHtml();
        $this->assertSame('', (string) ob_get_clean());
    }

    public function testDefaultColumnsAndFallbackValues(): void
    {
        $table = new AllocatableInvoicesTable([
            [
                'type_no' => 12,
                'date_' => '2020-01-01',
                'amount' => 100.5,
                'payments' => '0.00',
                'unallocated' => null,
            ],
        ]);

        $html = $table->getHtml();

        $this->assertStringContainsString('Invoice Amount', $html);
        $this->assertStringContainsString('2020-01-01', $html);
        $this->assertStringContainsString('100.50', $html);
        $this->assertStringContainsString('12.00', $html);
        $this->assertStringContainsString('0.00', $html);
    }

    public function testCustomColumnsFormattersAndAttributes(): void
    {
        $columns = [
            'reference' => 'Reference',
            'amount' => [
                'label' => 'Amount',
                'thAttrs' => ['data-title' => 'amount'],
                'formatter' => function ($value, array $row) {
                    return strtoupper((string) ($row['reference'] ?? '')) . ':' . $value;
                },
                'attrs' => ['class' => 'money'],
            ],
            'missing' => 42,
        ];

        $table = new AllocatableInvoicesTable([
            [
                'reference' => 'abc',
                'amount' => 5,
            ],
        ], $columns);

        $html = $table->getHtml();

        $this->assertStringContainsString('Reference', $html);
        $this->assertStringContainsString('ABC:5', $html);
        $this->assertStringContainsString('data-title="amount"', $html);
        $this->assertStringContainsString('class="money"', $html);
        $this->assertStringContainsString('42', $html);
        $this->assertSame($html, $this->render($table));
    }

    private function render(AllocatableInvoicesTable $table): string
    {
        ob_start();
        $table->toHtml();
        return (string) ob_get_clean();
    }
}
