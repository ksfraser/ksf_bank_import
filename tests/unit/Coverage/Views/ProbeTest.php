<?php
declare(strict_types=1);
namespace Ksfraser\FaBankImport\Tests\Coverage\Views;
use Ksfraser\FaBankImport\Views\DataProviders\CustomerDataProvider;
use Ksfraser\FaBankImport\Services\PartnerMatcher;
use PHPUnit\Framework\TestCase;
final class ProbeTest extends TestCase
{
    public function testProbe(): void
    {
        $dp = $this->createMock(CustomerDataProvider::class);
        $dp->method('getCustomers')->willReturn([1 => ['debtor_no' => 1, 'name' => 'A']]);
        $dp->method('hasBranches')->willReturn(true);
        $dp->method('getBranches')->willReturn([1 => ['branch_code' => 1, 'br_name' => 'Branch A']]);
        $pm = $this->createMock(PartnerMatcher::class);
        $v = new \Ksfraser\FaBankImport\Views\CustomerPartnerTypeView(1, 'X', '2020-01-01', $dp, 1, 2, $pm);
        $h = $v->getHtml();
        $this->assertStringContainsString('Branch A', $h);
    }
}
