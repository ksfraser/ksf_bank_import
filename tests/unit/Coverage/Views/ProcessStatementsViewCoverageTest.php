<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Views;

use Ksfraser\FaBankImport\Views\ProcessStatementsView;
use PHPUnit\Framework\TestCase;

final class ProcessStatementsViewCoverageTest extends TestCase
{
    public function testPaginationRendersPreviousAndNextWhenInTheMiddle(): void
    {
        $view = new ProcessStatementsView([], [], []);
        $view->setPaginationData([
            'current_page' => 2,
            'total_pages' => 3,
            'total_count' => 30,
            'limit' => 10,
        ]);

        $html = $view->render();

        $this->assertStringContainsString('Page 2 of 3', $html);
        $this->assertStringContainsString('value="previous"', $html);
        $this->assertStringContainsString('value="next"', $html);
    }

    public function testPaginationDisablesPreviousAndNextAtTheEdges(): void
    {
        $view = new ProcessStatementsView([], [], []);
        $view->setPaginationData([
            'current_page' => 1,
            'total_pages' => 1,
            'total_count' => 0,
            'limit' => 10,
        ]);

        $html = $view->render();

        $this->assertStringContainsString('disabled', $html);
        $this->assertStringNotContainsString('value="previous"', $html);
        $this->assertStringNotContainsString('value="next"', $html);
    }

    public function testRenderWithoutPaginationDataOmitsControls(): void
    {
        $view = new ProcessStatementsView([], [], []);

        $html = $view->render();

        $this->assertStringNotContainsString('pagination-controls', $html);
    }

    public function testEmptyTransactionRowRendersNoDataMessage(): void
    {
        $view = new ProcessStatementsView(['T1' => []], [], []);

        $html = $view->render();

        $this->assertStringContainsString('No transaction data', $html);
    }
}
