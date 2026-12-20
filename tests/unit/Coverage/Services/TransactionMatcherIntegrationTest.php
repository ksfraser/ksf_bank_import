<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Services;

require_once __DIR__ . '/../../Services/Support/fa_db_stubs_services.php';

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Services\TransactionMatcherIntegration;
use Ksfraser\FaBankImport\Services\TransactionMatchResult;
use Ksfraser\FaBankImport\Tests\Unit\Services\Support\FaDbFake;

class TransactionMatcherIntegrationTest extends TestCase
{
    /** @var FaDbFake */
    private $fake;

    protected function setUp(): void
    {
        $this->fake = FaDbFake::activate();
    }

    protected function tearDown(): void
    {
        FaDbFake::deactivate();
    }

    public function testMatchTransactionBuildsAllBucketsAndMemoHint(): void
    {
        $this->fake->on('bi_partners_data', array(
            array('partner_type' => 1, 'c' => 2),
            array('partner_type' => 2, 'c' => 1),
        ));
        $this->fake->on('suppliers', array(
            array('supplier_id' => 1, 'supp_name' => 'ACME', 'supp_account_no' => '123'),
        ));
        $this->fake->on('debtors_master', array(
            array('debtor_no' => 2, 'name' => 'ACME', 'address' => '123'),
        ));
        $this->fake->on('bank_accounts', array());

        $integration = new TransactionMatcherIntegration();
        $results = $integration->matchTransaction((object) array(
            'otherBankAccount' => '123',
            'memo' => 'E-TRANSFER;ACME;REF1',
            'amount' => 100.0,
        ));

        $this->assertArrayHasKey('supplier', $results);
        $this->assertArrayHasKey('customer', $results);
        $this->assertArrayHasKey('bank_transfer', $results);
        $this->assertArrayHasKey('best_match', $results);
        $this->assertSame(4, $this->fake->queryCount());
    }

    public function testMatchTransactionWithoutMemoHintSkipsHintQuery(): void
    {
        $this->fake->on('suppliers', array());
        $this->fake->on('debtors_master', array());
        $this->fake->on('bank_accounts', array());

        $integration = new TransactionMatcherIntegration();
        $results = $integration->matchTransaction((object) array(
            'memo' => 'ORDINARY PURCHASE',
            'amount' => 10.0,
        ), 'supplier');

        $this->assertSame(array(), $results['supplier']);
        $this->assertSame(3, $this->fake->queryCount());
    }

    public function testCreateMatcherCoversEachBranch(): void
    {
        $integration = new TransactionMatcherIntegration();
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, 'createMatcher');
        $method->setAccessible(true);

        $this->assertInstanceOf(
            \Ksfraser\FaBankImport\Services\TransactionPartnerMatcher::class,
            $method->invoke($integration, 'supplier')
        );
        $this->assertInstanceOf(
            \Ksfraser\FaBankImport\Services\TransactionPartnerMatcher::class,
            $method->invoke($integration, 'customer')
        );
        $this->assertInstanceOf(
            \Ksfraser\FaBankImport\Services\TransactionPartnerMatcher::class,
            $method->invoke($integration, 'unified')
        );
    }

    public function testExtractMemoFingerprintHandlesEveryBranch(): void
    {
        $integration = new TransactionMatcherIntegration();
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, 'extractMemoFingerprint');
        $method->setAccessible(true);

        $this->assertSame('', $method->invoke($integration, '   '));
        $this->assertSame('', $method->invoke($integration, 'ORDINARY PURCHASE'));
        $this->assertSame('ACME REF', $method->invoke($integration, 'E-TRANSFER; ACME REF; 123'));
        $this->assertSame('INTERAC ONLYMEMO', $method->invoke($integration, 'INTERAC ONLYMEMO'));

        $long = 'E-TRANSFER;' . str_repeat('A', 60) . ';tail';
        $this->assertSame(str_repeat('A', 48), $method->invoke($integration, $long));
    }

    public function testGetMemoTypeHintReturnsNullForBlankFingerprint(): void
    {
        $integration = new TransactionMatcherIntegration();
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, 'getMemoTypeHint');
        $method->setAccessible(true);

        $this->assertNull($method->invoke($integration, 'ORDINARY PURCHASE'));
        $this->assertSame(0, $this->fake->queryCount());
    }

    public function testGetMemoTypeHintReturnsNullWhenNoRows(): void
    {
        $this->fake->on('bi_partners_data', array());

        $integration = new TransactionMatcherIntegration();
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, 'getMemoTypeHint');
        $method->setAccessible(true);

        $this->assertNull($method->invoke($integration, 'E-TRANSFER;ACME;1'));
    }

    public function testGetMemoTypeHintReturnsCustomerWhenCustomerHistoryWins(): void
    {
        $this->fake->on('bi_partners_data', array(
            array('partner_type' => PT_CUSTOMER, 'c' => 5),
            array('partner_type' => PT_SUPPLIER, 'c' => 1),
        ));

        $integration = new TransactionMatcherIntegration();
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, 'getMemoTypeHint');
        $method->setAccessible(true);

        $this->assertSame('customer', $method->invoke($integration, 'E-TRANSFER;ACME;1'));
    }

    public function testGetMemoTypeHintReturnsSupplierWhenSupplierHistoryWins(): void
    {
        $this->fake->on('bi_partners_data', array(
            array('partner_type' => PT_SUPPLIER, 'c' => 5),
            array('partner_type' => PT_CUSTOMER, 'c' => 1),
        ));

        $integration = new TransactionMatcherIntegration();
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, 'getMemoTypeHint');
        $method->setAccessible(true);

        $this->assertSame('supplier', $method->invoke($integration, 'E-TRANSFER;ACME;1'));
    }

    public function testGetMemoTypeHintReturnsNullOnTie(): void
    {
        $this->fake->on('bi_partners_data', array(
            array('partner_type' => PT_SUPPLIER, 'c' => 3),
            array('partner_type' => PT_CUSTOMER, 'c' => 3),
        ));

        $integration = new TransactionMatcherIntegration();
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, 'getMemoTypeHint');
        $method->setAccessible(true);

        $this->assertNull($method->invoke($integration, 'E-TRANSFER;ACME;1'));
    }

    public function testArrayLoadersReturnExpectedShapes(): void
    {
        $this->fake->on('suppliers', array(
            array('supplier_id' => 1, 'supp_name' => 'ACME', 'supp_account_no' => '111'),
        ));
        $this->fake->on('debtors_master', array(
            array('debtor_no' => 2, 'name' => 'BETA', 'address' => '222'),
        ));
        $this->fake->on('bank_accounts', array(
            array('id' => 3, 'bank_name' => 'BANK', 'bank_account_number' => '333'),
        ));

        $integration = new TransactionMatcherIntegration();

        $suppliers = $this->invokePrivate($integration, 'loadAllSuppliersAsArrays');
        $customers = $this->invokePrivate($integration, 'loadAllCustomersAsArrays');
        $bankAccounts = $this->invokePrivate($integration, 'loadAllBankAccountsAsArrays');

        $this->assertSame(array('partner_id' => 1, 'name' => 'ACME', 'account' => '111'), $suppliers[0]);
        $this->assertSame(array('partner_id' => 2, 'name' => 'BETA', 'account' => '222'), $customers[0]);
        $this->assertSame(array('partner_id' => 3, 'name' => 'BANK', 'account' => '333'), $bankAccounts[0]);
    }

    public function testObjectLoadersAndCandidates(): void
    {
        $this->fake->on('debtors_master', array(
            array('debtor_no' => 2, 'name' => 'BETA', 'address' => '222'),
        ));
        $this->fake->on('bank_accounts', array(
            array('id' => 3, 'bank_name' => 'BANK', 'bank_account_number' => '333'),
        ));

        $integration = new TransactionMatcherIntegration();

        $customers = $this->invokePrivate($integration, 'loadAllCustomers');
        $bankAccounts = $this->invokePrivate($integration, 'loadAllBankAccounts');

        $this->assertSame(2, $customers[0]->getPartnerId());
        $this->assertSame('BETA', $customers[0]->getPartnerName());
        $this->assertSame('CU', $customers[0]->getPartnerType());
        $this->assertSame('222', $customers[0]->getPartnerAccount());

        $this->assertSame(3, $bankAccounts[0]->getPartnerId());
        $this->assertSame('BANK', $bankAccounts[0]->getPartnerName());
        $this->assertSame('BT', $bankAccounts[0]->getPartnerType());
        $this->assertSame('333', $bankAccounts[0]->getPartnerAccount());
    }

    public function testLoadAllSuppliersCreatesCandidates(): void
    {
        $this->fake->on('suppliers', array(
            array('supplier_id' => 1, 'supp_name' => 'ACME', 'supp_account_no' => '111'),
        ));

        $integration = new TransactionMatcherIntegration();

        $suppliers = $this->invokePrivate($integration, 'loadAllSuppliers');
        $this->assertCount(1, $suppliers);
        $this->assertSame(1, $suppliers[0]->getPartnerId());
        $this->assertSame('ACME', $suppliers[0]->getPartnerName());
        $this->assertSame(1, $suppliers[0]->getPartnerType());
    }

    public function testCreateSupplierCandidateBuildsVendorCandidate(): void
    {
        $integration = new TransactionMatcherIntegration();
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, 'createSupplierCandidate');
        $method->setAccessible(true);

        $candidate = $method->invoke($integration, array(
            'supplier_id' => 1,
            'supp_name' => 'ACME',
            'supp_account_no' => '111',
        ));

        $this->assertSame(1, $candidate->getPartnerId());
        $this->assertSame('ACME', $candidate->getPartnerName());
        $this->assertSame(1, $candidate->getPartnerType());
        $this->assertSame('111', $candidate->getPartnerAccount());
    }

    public function testFormatMatchesByTypeMapsEveryField(): void
    {
        $integration = new TransactionMatcherIntegration();
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, 'formatMatchesByType');
        $method->setAccessible(true);

        $formatted = $method->invoke($integration, array(
            new TransactionMatchResult(7, 'A&B', 81.9, 'SP'),
        ));

        $this->assertSame(array(array(
            'partner_id' => 7,
            'partner_name' => 'A&amp;B',
            'score' => 81,
            'confidence_percent' => '81%',
            'meets_threshold' => true,
        )), $formatted);

        $low = $method->invoke($integration, array(
            new TransactionMatchResult(8, 'LOW', 49.0, 'CU'),
        ));
        $this->assertFalse($low[0]['meets_threshold']);
    }

    public function testFormatResultsForDisplayBestMatchAndEmptyBuckets(): void
    {
        $integration = new TransactionMatcherIntegration();
        $best = new class {
            public function getPartnerId(): int { return 1; }
            public function getPartnerName(): string { return 'A&B'; }
            public function getPartnerType(): string { return 'SP'; }
            public function getScore(): float { return 80.0; }
            public function meetsThreshold(): bool { return true; }
        };

        $formatted = $integration->formatResultsForDisplay(array(
            'best_match' => $best,
            'supplier' => array(),
            'customer' => array(),
            'bank_transfer' => array(),
        ));

        $this->assertSame(1, $formatted['best_match']['partner_id']);
        $this->assertSame('A&amp;B', $formatted['best_match']['partner_name']);
        $this->assertSame('SP', $formatted['best_match']['partner_type']);
        $this->assertSame(80, $formatted['best_match']['score']);
        $this->assertSame('80%', $formatted['best_match']['confidence_percent']);
        $this->assertTrue($formatted['best_match']['meets_threshold']);
        $this->assertSame(array(), $formatted['supplier_matches']);
        $this->assertSame(array(), $formatted['customer_matches']);
        $this->assertSame(array(), $formatted['bank_matches']);

        $empty = $integration->formatResultsForDisplay(array('best_match' => null));
        $this->assertNull($empty['best_match']);
        $this->assertSame(array(), $empty['supplier_matches']);
        $this->assertSame(array(), $empty['customer_matches']);
        $this->assertSame(array(), $empty['bank_matches']);
    }

    public function testGetBestMatchDisplayStringCoversEveryLabel(): void
    {
        $integration = new TransactionMatcherIntegration();

        $this->assertSame('', $integration->getBestMatchDisplayString(null));
        $this->assertSame(
            'Suggested: A&amp;B (80% confidence - Supplier)',
            $integration->getBestMatchDisplayString(new TransactionMatchResult(1, 'A&B', 80.0, 'SP'))
        );
        $this->assertSame(
            'Suggested: CU (70% confidence - Customer)',
            $integration->getBestMatchDisplayString(new TransactionMatchResult(2, 'CU', 70.0, 'CU'))
        );
        $this->assertSame(
            'Suggested: BT (60% confidence - Bank Transfer)',
            $integration->getBestMatchDisplayString(new TransactionMatchResult(3, 'BT', 60.0, 'BT'))
        );
        $this->assertSame(
            'Suggested: XX (50% confidence - XX)',
            $integration->getBestMatchDisplayString(new TransactionMatchResult(4, 'XX', 50.0, 'XX'))
        );
        $this->assertSame(
            'Suggested: lower (50% confidence - supplier)',
            $integration->getBestMatchDisplayString(new TransactionMatchResult(5, 'lower', 50.0, 'supplier'))
        );
    }

    private function invokePrivate(TransactionMatcherIntegration $integration, string $methodName): array
    {
        $method = new \ReflectionMethod(TransactionMatcherIntegration::class, $methodName);
        $method->setAccessible(true);

        return $method->invoke($integration);
    }
}
