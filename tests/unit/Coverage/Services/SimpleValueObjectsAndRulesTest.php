<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Services;

require_once __DIR__ . '/Support/ValueKeyword.php';
require_once __DIR__ . '/Support/MatchFixtures.php';
require_once __DIR__ . '/../../Services/Support/fa_db_stubs_services.php';

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Config\BankImportConfig;
use Ksfraser\FaBankImport\Services\CustomerMatchingConfiguration;
use Ksfraser\FaBankImport\Services\CustomerScoringEngineFactory;
use Ksfraser\FaBankImport\Services\PartnerMatcherFactory;
use Ksfraser\FaBankImport\Services\Rules\AmountMatchRule;
use Ksfraser\FaBankImport\Services\Rules\BankAccountMatchRule;
use Ksfraser\FaBankImport\Services\Rules\InvoiceDetectionRule;
use Ksfraser\FaBankImport\Services\Rules\RefundDetectionRule;
use Ksfraser\FaBankImport\Services\Rules\VendorNameMatchRule;
use Ksfraser\FaBankImport\Services\Scoring\AmountRangeRule;
use Ksfraser\FaBankImport\Services\Scoring\RecencyRule;
use Ksfraser\FaBankImport\Services\Scoring\ScoringEngineFactory;
use Ksfraser\FaBankImport\Services\Scoring\TypeConsistencyRule;
use Ksfraser\FaBankImport\Services\SupplierMatchResult;
use Ksfraser\FaBankImport\Services\SupplierMatchingConfiguration;
use Ksfraser\FaBankImport\Services\TransactionMatchResult;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\Services\Support\MatchFixtures;
use Ksfraser\FaBankImport\Tests\Unit\Services\Support\FaDbFake;
use Ksfraser\FaBankImport\Services\TransactionCounter;

/**
 * Coverage for the small value objects, configuration objects, scoring rules
 * and factories in the Services layer.
 */
class SimpleValueObjectsAndRulesTest extends TestCase
{
    use MatchFixtures;

    public function testTransactionCounterReturnsTheQueriedCount(): void
    {
        $fake = FaDbFake::activate();
        try {
            $fake->on('bi_transactions', array(array('cnt' => 7)));

            $this->assertSame(7, (new TransactionCounter())->count(' WHERE 1=1'));
            $this->assertStringContainsString('SELECT COUNT(*)', $fake->queries[0]['sql']);
        } finally {
            FaDbFake::deactivate();
        }
    }

    public function testTransactionMatchResultClampsAndSerialises(): void
    {
        $low = new TransactionMatchResult(1, 'A', -10.0, 'supplier');
        $this->assertSame(0.0, $low->getScore());
        $this->assertTrue($low->meetsThreshold(0));
        $this->assertFalse($low->meetsThreshold(1));

        $high = new TransactionMatchResult(2, 'B', 150.0, 'customer');
        $this->assertSame(100.0, $high->getScore());
        $this->assertSame(2, $high->getPartnerId());
        $this->assertSame('B', $high->getPartnerName());
        $this->assertSame('customer', $high->getPartnerType());
        $this->assertSame(
            array('partner_id' => 2, 'partner_name' => 'B', 'score' => 100.0, 'partner_type' => 'customer'),
            $high->toArray()
        );
    }

    public function testSupplierMatchResultDelegatesEveryAccessor(): void
    {
        $config = new SupplierMatchingConfiguration();
        $best = array('supplier_id' => 7, 'confidence' => 90);
        $result = new SupplierMatchResult(array($best), 'auto', $config);

        $this->assertSame(array($best), $result->getMatches());
        $this->assertSame(1, $result->getMatchCount());
        $this->assertSame($best, $result->getBestMatch());
        $this->assertSame(7, $result->getBestSupplierId());
        $this->assertSame('auto', $result->getDecision());
        $this->assertTrue($result->isAutoMatch());
        $this->assertFalse($result->isManualSelection());
        $this->assertFalse($result->isNoMatch());
        $this->assertSame($config, $result->getConfiguration());
        $this->assertSame($best, $result->getBestMatch());
        $this->assertSame(
            array(
                'matches' => array($best),
                'decision' => 'auto',
                'match_count' => 1,
                'best_supplier_id' => 7,
                'is_auto_match' => true,
                'is_manual' => false,
                'is_no_match' => false,
            ),
            $result->toArray()
        );

        $manual = new SupplierMatchResult(array(), 'manual', $config);
        $this->assertTrue($manual->isManualSelection());
        $this->assertSame('manual', $manual->getDecision());
        $this->assertNull($manual->getBestMatch());
        $this->assertNull($manual->getBestSupplierId());

        $none = new SupplierMatchResult(array(), 'no_match', $config);
        $this->assertTrue($none->isNoMatch());
        $this->assertSame('no_match', $none->getDecision());
    }

    public function testSupplierConfigurationCoversEverySetter(): void
    {
        $config = new SupplierMatchingConfiguration();

        $this->assertSame(0, $config->getWeight('missing'));
        $config->setWeight('vendor_name', 42);
        $this->assertSame(42, $config->getWeight('vendor_name'));
        $config->setWeights(array('vendor_name' => 9));
        $this->assertSame(array('vendor_name' => 9), $config->getWeights());

        $config->setMinimumConfidenceThreshold(65);
        $this->assertSame(65, $config->getMinimumConfidenceThreshold());

        $config->setMaximumAutoMatches(4);
        $this->assertSame(4, $config->getMaximumAutoMatches());

        $config->setAmountTolerance(2.5);
        $this->assertSame(2.5, $config->getAmountTolerance());

        $this->assertSame($config, $config->setProdDefaults());
        $this->assertSame(50, $config->getMinimumConfidenceThreshold());
        $this->assertSame(2, $config->getMaximumAutoMatches());
        $this->assertSame(1.0, $config->getAmountTolerance());
        $this->assertSame(30, $config->getWeight('vendor_name'));
    }

    public function testCustomerConfigurationCoversEverySetter(): void
    {
        $config = new CustomerMatchingConfiguration();

        $this->assertSame(0, $config->getWeight('missing'));
        $this->assertSame($config, $config->setWeight('customer_name', 25));
        $this->assertSame(25, $config->getWeight('customer_name'));
        $this->assertSame($config, $config->setWeights(array('customer_name' => 5)));
        $this->assertSame(array('customer_name' => 5), $config->getWeights());

        $this->assertSame($config, $config->setMinimumConfidenceThreshold(150));
        $this->assertSame(100, $config->getMinimumConfidenceThreshold());
        $config->setMinimumConfidenceThreshold(-10);
        $this->assertSame(0, $config->getMinimumConfidenceThreshold());

        $this->assertSame($config, $config->setMaximumAutoMatches(0));
        $this->assertSame(1, $config->getMaximumAutoMatches());
        $config->setMaximumAutoMatches(6);
        $this->assertSame(6, $config->getMaximumAutoMatches());

        $this->assertSame($config, $config->setAmountTolerance(-3.0));
        $this->assertSame(0.0, $config->getAmountTolerance());
        $config->setAmountTolerance(4.5);
        $this->assertSame(4.5, $config->getAmountTolerance());

        $this->assertSame($config, $config->setProdDefaults());
        $this->assertSame(50, $config->getMinimumConfidenceThreshold());
        $this->assertSame(2, $config->getMaximumAutoMatches());
        $this->assertSame(2.0, $config->getAmountTolerance());
        $this->assertSame(20, $config->getWeight('customer_name'));
    }

    public function testServiceRulesCoverAllBranches(): void
    {
        $match = $this->makeCandidate();

        $bank = new BankAccountMatchRule();
        $this->assertSame(0.0, $bank->calculateScore(array(), $match));
        $this->assertSame(100.0, $bank->calculateScore(array('account' => ' 123 ', 'partner_account' => '123'), $match));
        $this->assertSame(-50.0, $bank->calculateScore(array('account' => '1', 'partner_account' => '2'), $match));
        $this->assertSame('bank_account', $bank->getName());
        $this->assertSame(100.0, $bank->getMaxBoost());
        $this->assertSame(-50.0, $bank->getMinReduction());

        $vendor = new VendorNameMatchRule();
        $this->assertSame(0.0, $vendor->calculateScore(array(), $this->makeCandidate(1, '')));
        $this->assertSame(30.0, $vendor->calculateScore(array('memo' => 'PAY ACME CORP'), $match));
        $this->assertSame(15.0, $vendor->calculateScore(array('description' => 'ACME PAYMENT'), $match));
        $this->assertSame(-5.0, $vendor->calculateScore(array('description' => 'OTHER'), $match));
        $this->assertSame('vendor_name', $vendor->getName());
        $this->assertSame(30.0, $vendor->getMaxBoost());
        $this->assertSame(-5.0, $vendor->getMinReduction());

        $amount = new AmountMatchRule(1.0);
        $this->assertSame(-5.0, $amount->calculateScore(array(), $match));
        $this->assertSame(20.0, $amount->calculateScore(array('amount' => 100, 'partner_amount' => 100), $match));
        $this->assertEqualsWithDelta(10.1, $amount->calculateScore(array('amount' => 100, 'partner_amount' => 101), $match), 0.01);
        $this->assertSame(-20.0, $amount->calculateScore(array('amount' => 100, 'partner_amount' => 200), $match));
        $this->assertSame('amount_match', $amount->getName());
        $this->assertSame(20.0, $amount->getMaxBoost());
        $this->assertSame(-20.0, $amount->getMinReduction());

        $invoice = new InvoiceDetectionRule();
        $this->assertSame(10.0, $invoice->calculateScore(array('is_invoice' => true), $match));
        $this->assertSame(10.0, $invoice->calculateScore(array('type' => 20), $match));
        $this->assertSame(0.0, $invoice->calculateScore(array(), $match));
        $this->assertSame('invoice_detection', $invoice->getName());
        $this->assertSame(10.0, $invoice->getMaxBoost());
        $this->assertSame(0.0, $invoice->getMinReduction());

        $refund = new RefundDetectionRule();
        $this->assertSame(10.0, $refund->calculateScore(array('is_refund' => true), $match));
        $this->assertSame(10.0, $refund->calculateScore(array('type' => RefundDetectionRule::ST_CUSTINVOICE), $match));
        $this->assertSame(10.0, $refund->calculateScore(array('type' => RefundDetectionRule::ST_CUSTREFUND), $match));
        $this->assertSame(0.0, $refund->calculateScore(array(), $match));
        $this->assertSame('refund_detection', $refund->getName());
        $this->assertSame(10.0, $refund->getMaxBoost());
        $this->assertSame(0.0, $refund->getMinReduction());
    }

    public function testScoringRulesCoverAllBranches(): void
    {
        $supplier = $this->makeCandidate(1, 'ACME', '1', 1);
        $customer = $this->makeCandidate(2, 'ACME', '2', 2);
        $bank = $this->makeCandidate(3, 'ACME', '3', 3);

        $amount = new AmountRangeRule();
        $this->assertSame(0.0, $amount->calculateScore(array(), $supplier));
        $this->assertSame(-5.0, $amount->calculateScore(array('amount' => 4.99), $supplier));
        $this->assertSame(-2.0, $amount->calculateScore(array('amount' => 10), $supplier));
        $this->assertSame(3.0, $amount->calculateScore(array('amount' => 1000), $supplier));
        $this->assertSame(2.0, $amount->calculateScore(array('amount' => -1001), $supplier));
        $this->assertSame('AmountRangeRule', $amount->getName());
        $this->assertSame(3.0, $amount->getMaxBoost());
        $this->assertSame(-5.0, $amount->getMinReduction());

        $recency = new RecencyRule();
        $this->assertSame(0.0, $recency->calculateScore(array(), $supplier));
        $this->assertSame(5.0, $recency->calculateScore(array('date' => date('Y-m-d')), $supplier));
        $this->assertSame(3.0, $recency->calculateScore(array('date' => date('Y-m-d', time() - 10 * 86400)), $supplier));
        $this->assertSame(1.0, $recency->calculateScore(array('date' => date('Y-m-d', time() - 40 * 86400)), $supplier));
        $this->assertSame(-2.0, $recency->calculateScore(array('date' => date('Y-m-d', time() - 200 * 86400)), $supplier));
        $this->assertSame('RecencyRule', $recency->getName());
        $this->assertSame(5.0, $recency->getMaxBoost());
        $this->assertSame(-2.0, $recency->getMinReduction());

        $type = new TypeConsistencyRule();
        $this->assertSame(0.0, $type->calculateScore(array(), $supplier));
        $this->assertSame(3.0, $type->calculateScore(array('type' => 'ach'), $supplier));
        $this->assertSame(3.0, $type->calculateScore(array('type' => 'deposit'), $customer));
        $this->assertSame(0.0, $type->calculateScore(array('type' => 'deposit'), $supplier));
        $this->assertSame(0.0, $type->calculateScore(array('type' => 'other'), $bank));
        $this->assertSame('TypeConsistencyRule', $type->getName());
        $this->assertSame(3.0, $type->getMaxBoost());
        $this->assertSame(0.0, $type->getMinReduction());
    }

    public function testFactoriesCoverConfigurationAndCustomCreation(): void
    {
        BankImportConfig::resetToDefaults();

        $engine = ScoringEngineFactory::create();
        $this->assertSame(3, $engine->getRuleCount());

        $custom = ScoringEngineFactory::createWithWeights(2.0, 0.5, 1.5);
        $this->assertSame(2.0, $custom->getRuleWeight('RecencyRule'));
        $this->assertSame(0.5, $custom->getRuleWeight('AmountRangeRule'));
        $this->assertSame(1.5, $custom->getRuleWeight('TypeConsistencyRule'));

        $mixed = ScoringEngineFactory::createWithWeights(2.0);
        $this->assertSame(2.0, $mixed->getRuleWeight('RecencyRule'));

        $this->expectException(\InvalidArgumentException::class);
        ScoringEngineFactory::createWithWeights(0.0);
    }

    public function testCustomerFactoryExposesItsConfiguration(): void
    {
        $config = new CustomerMatchingConfiguration();
        $factory = new CustomerScoringEngineFactory($config);

        $this->assertSame($config, $factory->getConfiguration());
        $this->assertSame(4, $factory->createEngine()->getRuleCount());
    }

    public function testPartnerMatcherFactoryCreatesCustomMatcher(): void
    {
        $config = new SupplierMatchingConfiguration();
        $engine = new \Ksfraser\FaBankImport\Services\Scoring\ScoringRuleEngine();

        $matcher = PartnerMatcherFactory::createCustom($engine, $config);

        $this->assertInstanceOf(\Ksfraser\FaBankImport\Services\TransactionPartnerMatcher::class, $matcher);
        $this->assertInstanceOf(
            \Ksfraser\FaBankImport\Services\TransactionPartnerMatcher::class,
            PartnerMatcherFactory::createSupplierMatcher()
        );
        $this->assertInstanceOf(
            \Ksfraser\FaBankImport\Services\TransactionPartnerMatcher::class,
            PartnerMatcherFactory::createCustomerMatcher()
        );
        $this->assertInstanceOf(
            \Ksfraser\FaBankImport\Services\TransactionPartnerMatcher::class,
            PartnerMatcherFactory::createUnifiedMatcher()
        );
        $this->assertInstanceOf(
            \Ksfraser\FaBankImport\Services\TransactionPartnerMatcher::class,
            PartnerMatcherFactory::createSharedEngineMatcher()
        );
    }
}
