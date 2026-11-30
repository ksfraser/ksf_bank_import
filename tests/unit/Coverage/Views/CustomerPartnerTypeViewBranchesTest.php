<?php

declare(strict_types=1);

namespace {
    if (!class_exists('fa_customer_payment', false)) {
        class fa_customer_payment
        {
            public static $mode = 'ok';
            public static $rows = array();
            private $values = array();

            public function set($key, $value)
            {
                $this->values[$key] = $value;
            }

            public function get_alloc_details()
            {
                if (self::$mode === 'throw') {
                    throw new \RuntimeException('alloc failure');
                }
                return self::$rows;
            }
        }
    }
}

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Views {

    use PHPUnit\Framework\TestCase;
    use Ksfraser\FaBankImport\Services\PartnerMatcher;
    use Ksfraser\FaBankImport\Views\CustomerPartnerTypeView;
    use Ksfraser\FaBankImport\Views\DataProviders\CustomerDataProvider;

    class CustomerPartnerTypeViewBranchesTest extends TestCase
    {
        private function provider(): CustomerDataProvider
        {
            $provider = $this->createMock(CustomerDataProvider::class);
            $provider->method('getCustomers')->willReturn(array(
                array('debtor_no' => null, 'name' => 'Broken'),
                array('debtor_no' => 7, 'name' => 'Seven'),
            ));
            $provider->method('hasBranches')->willReturn(true);
            $provider->method('getBranches')->willReturn(array(
                array('branch_code' => null, 'br_name' => 'Broken branch'),
                array('branch_code' => 3, 'br_name' => 'Branch three'),
            ));
            return $provider;
        }

        private function view(CustomerDataProvider $provider): CustomerPartnerTypeView
        {
            return new CustomerPartnerTypeView(
                9,
                'ACCT',
                '2026-01-01',
                $provider,
                7,
                3,
                $this->createMock(PartnerMatcher::class)
            );
        }

        public function testSkipsNullCustomerAndBranchAndSelectsBranch(): void
        {
            $html = $this->view($this->provider())->getHtml();
            $this->assertStringNotContainsString('Broken branch', $html);
            $this->assertStringContainsString('Branch three', $html);
            $this->assertStringContainsString('selected', $html);
        }

        public function testAllocatableInvoicesAppendedAndEmptyAndFailureBranches(): void
        {
            \fa_customer_payment::$mode = 'ok';
            \fa_customer_payment::$rows = array(array('type_no' => 1));
            $html = $this->view($this->provider())->getHtml();
            $this->assertStringContainsString('Invoices to Pay', $html);

            \fa_customer_payment::$rows = array();
            $html = $this->view($this->provider())->getHtml();
            $this->assertStringNotContainsString('Invoices to Pay', $html);

            \fa_customer_payment::$mode = 'throw';
            $html = $this->view($this->provider())->getHtml();
            $this->assertStringNotContainsString('Invoices to Pay', $html);
        }
    }
}
