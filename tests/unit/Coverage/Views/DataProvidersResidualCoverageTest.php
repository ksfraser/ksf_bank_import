<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Views;

use Ksfraser\FaBankImport\Views\DataProviders\CustomerDataProvider;
use Ksfraser\FaBankImport\Views\DataProviders\QuickEntryDataProvider;
use Ksfraser\FaBankImport\Views\DataProviders\SupplierDataProvider;
use PHPUnit\Framework\TestCase;

final class DataProvidersResidualCoverageTest extends TestCase
{
    protected function setUp(): void
    {
        CustomerDataProvider::reset();
        SupplierDataProvider::reset();
        QuickEntryDataProvider::reset();
    }

    protected function tearDown(): void
    {
        CustomerDataProvider::reset();
        SupplierDataProvider::reset();
        QuickEntryDataProvider::reset();
    }

    public function testCustomerGetBranchLoadsOnFirstCall(): void
    {
        $provider = CustomerDataProvider::getInstance();

        $this->assertNull($provider->getBranch(1, 'BR1'));
    }

    public function testCustomerLoadIsIdempotent(): void
    {
        $provider = CustomerDataProvider::getInstance();
        $provider->getCustomers();

        $method = new \ReflectionMethod(CustomerDataProvider::class, 'loadCustomers');
        $method->setAccessible(true);
        $method->invoke($provider);

        $this->assertSame(2, $provider->getCount());
    }

    public function testCustomerGetCountLoadsOnFirstCall(): void
    {
        $provider = CustomerDataProvider::getInstance();

        $this->assertSame(2, $provider->getCount());
    }

    public function testSupplierGetCountLoadsOnFirstCall(): void
    {
        $provider = SupplierDataProvider::getInstance();

        $this->assertSame(2, $provider->getCount());
    }

    public function testSupplierLoadIsIdempotent(): void
    {
        $provider = SupplierDataProvider::getInstance();
        $provider->getSuppliers();

        $method = new \ReflectionMethod(SupplierDataProvider::class, 'loadSuppliers');
        $method->setAccessible(true);
        $method->invoke($provider);

        $this->assertSame(2, $provider->getCount());
    }

    public function testQuickEntryLoadIsIdempotent(): void
    {
        $provider = QuickEntryDataProvider::forDeposit();
        $provider->getEntries();

        $method = new \ReflectionMethod(QuickEntryDataProvider::class, 'loadEntries');
        $method->setAccessible(true);
        $method->invoke($provider);

        $this->assertSame(2, $provider->getCount());
    }
}
