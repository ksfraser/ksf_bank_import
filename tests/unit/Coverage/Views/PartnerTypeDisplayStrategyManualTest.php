<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Views;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Views\PartnerTypeDisplayStrategy;

require_once dirname(__DIR__, 4) . '/Views/PartnerTypeDisplayStrategy.php';

class PartnerTypeDisplayStrategyManualTest extends TestCase
{
    public function testManualSettlementRendersRegistryOptions(): void
    {
        $strategy = new PartnerTypeDisplayStrategy(array('id' => 42, 'transactionDC' => 'D'));
        $fragment = $strategy->render('MA');
        $html = $fragment->getHtml();

        $this->assertStringContainsString('partnerId_42', $html);
        $this->assertStringContainsString('Existing_Type', $html);
        $this->assertStringContainsString('Existing_Entry', $html);
    }
}
