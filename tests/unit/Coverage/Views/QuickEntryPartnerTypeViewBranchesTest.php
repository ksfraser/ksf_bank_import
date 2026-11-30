<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Views;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Views\DataProviders\QuickEntryDataProvider;
use Ksfraser\FaBankImport\Views\QuickEntryPartnerTypeView;

class QuickEntryPartnerTypeViewBranchesTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_POST['partnerId_9']);
        parent::tearDown();
    }

    private function view(): QuickEntryPartnerTypeView
    {
        $provider = $this->createMock(QuickEntryDataProvider::class);
        $provider->method('getEntries')->willReturn(array(
            array('description' => 'broken'),
            array('id' => 4, 'description' => 'Deposit'),
        ));
        $provider->method('getEntry')->willReturnCallback(function ($id) {
            return $id === 4 ? array('base_desc' => 'Base description') : null;
        });

        return new QuickEntryPartnerTypeView(9, 'C', $provider);
    }

    public function testPlainAccessorsAndEmptyDescription(): void
    {
        $view = $this->view();
        $this->assertSame(9, $view->getLineItemId());
        $this->assertNull($view->getSelectedPartnerId());
        $this->assertNull($view->getSelectedPartnerDetailId());
        $html = $view->getHtml();
        $this->assertStringContainsString('Quick Entry:', $html);
        $this->assertStringNotContainsString('Base description', $html);

        ob_start();
        $view->toHtml();
        $this->assertStringContainsString('<select', ob_get_clean());
    }

    public function testSelectedEntryRendersDescription(): void
    {
        $_POST['partnerId_9'] = 4;
        $html = $this->view()->getHtml();
        $this->assertStringContainsString('Base description', $html);
        $this->assertStringContainsString('selected', $html);
    }

    public function testZeroAndMissingEntryFallBackToEmptyDescription(): void
    {
        $_POST['partnerId_9'] = 0;
        $html = $this->view()->getHtml();
        $this->assertStringNotContainsString('Base description', $html);

        $_POST['partnerId_9'] = 5;
        $html = $this->view()->getHtml();
        $this->assertStringNotContainsString('Base description', $html);
    }
}
