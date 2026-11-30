<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Services;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Services\Scoring\ScoringRule;
use Ksfraser\FaBankImport\Services\Scoring\ScoringRuleEngine;
use Ksfraser\FaBankImport\Services\Scoring\SupplierCandidate;
use Ksfraser\FaBankImport\Services\SupplierMatchingConfiguration;
use Ksfraser\FaBankImport\Services\TransactionMatchResult;
use Ksfraser\FaBankImport\Services\TransactionPartnerMatcher;
use Ksfraser\FaBankImport\Services\Matching\GenericMatcherAdapter;

class TransactionPartnerMatcherTest extends TestCase
{
    public function testMatchTransactionScoresAllBucketsAndSelectsBest(): void
    {
        $matcher = $this->makeMatcher(array(
            'SUP' => 10.0,
            'CUST' => 20.0,
            'BEST' => 30.0,
            'BANK' => 15.0,
        ));

        $results = $matcher->matchTransaction(
            array('amount' => 100, 'memo' => 'ORDINARY', 'type' => 'CHECK'),
            array(
                array('partner_id' => 1, 'name' => 'SUP', 'account' => '1'),
                array('partner_id' => 2, 'name' => 'BEST', 'account' => '2'),
            ),
            array(
                array('partner_id' => 3, 'name' => 'CUST', 'account' => '3'),
            ),
            array(
                array('bank_account_id' => 4, 'bank_account_name' => 'BANK', 'account_number' => '4'),
            )
        );

        $this->assertCount(2, $results['supplier']);
        $this->assertSame('BEST', $results['supplier'][0]->getPartnerName());
        $this->assertSame('SUP', $results['supplier'][1]->getPartnerName());
        $this->assertCount(1, $results['customer']);
        $this->assertCount(1, $results['bank_transfer']);
        $this->assertSame(2, $results['best_match']->getPartnerId());
        $this->assertSame(30.0, $results['best_match']->getScore());
    }

    public function testBankTransferCanBecomeTheBestMatch(): void
    {
        $matcher = $this->makeMatcher(array('SUP' => 10.0, 'BANK' => 30.0));

        $results = $matcher->matchTransaction(
            array(),
            array(array('partner_id' => 1, 'name' => 'SUP', 'account' => '1')),
            array(),
            array(array('bank_account_id' => 4, 'bank_account_name' => 'BANK', 'account_number' => '4'))
        );

        $this->assertSame(4, $results['best_match']->getPartnerId());
    }

    public function testGenericMatcherAdapterBucketPath(): void
    {
        $config = new SupplierMatchingConfiguration();
        $config->setMinimumConfidenceThreshold(10);
        $matcher = new TransactionPartnerMatcher(new ScoringRuleEngine(), $config, new GenericMatcherAdapter());

        $results = $matcher->matchTransaction(
            array('memo' => 'ACME', 'amount' => 100),
            array(
                array('partner_id' => 1, 'name' => 'ACME', 'account' => '1'),
                array('partner_id' => 2, 'name' => 'UNRELATED', 'account' => '2'),
            ),
            array(),
            array()
        );

        $this->assertNotEmpty($results['supplier']);
        $this->assertSame(1, $results['supplier'][0]->getPartnerId());
        $this->assertSame(1, $results['best_match']->getPartnerId());
    }

    public function testGenericMatcherAdapterSkipsZeroScoreEntries(): void
    {
        $config = new SupplierMatchingConfiguration();
        $config->setMinimumConfidenceThreshold(10);
        $matcher = new TransactionPartnerMatcher(
            new ScoringRuleEngine(),
            $config,
            new ZeroScoreAdapter()
        );

        $results = $matcher->matchTransaction(
            array('memo' => 'ACME'),
            array(
                array('partner_id' => 1, 'name' => 'ZERO', 'account' => '1'),
                array('partner_id' => 2, 'name' => 'KEEP', 'account' => '2'),
            ),
            array(),
            array()
        );

        $this->assertCount(1, $results['supplier']);
        $this->assertSame(2, $results['supplier'][0]->getPartnerId());
        $this->assertSame(2, $results['best_match']->getPartnerId());
    }

    public function testMatchTransactionDropsNonPositiveScoresAndLeavesBestNull(): void
    {
        $matcher = $this->makeMatcher(array('ZERO' => 0.0, 'NEG' => -5.0));

        $results = $matcher->matchTransaction(
            array('memo' => 'ORDINARY'),
            array(
                array('partner_id' => 1, 'name' => 'ZERO', 'account' => '1'),
                array('partner_id' => 2, 'name' => 'NEG', 'account' => '2'),
            ),
            array(),
            array()
        );

        $this->assertSame(array(), $results['supplier']);
        $this->assertNull($results['best_match']);
    }

    public function testEmptyCandidateBucketsReturnEmptyResults(): void
    {
        $matcher = $this->makeMatcher(array('X' => 30.0));

        $results = $matcher->matchTransaction(array());

        $this->assertSame(array(), $results['supplier']);
        $this->assertSame(array(), $results['customer']);
        $this->assertSame(array(), $results['bank_transfer']);
        $this->assertNull($results['best_match']);
    }

    public function testBestMatchBelowThresholdIsDiscarded(): void
    {
        $config = new SupplierMatchingConfiguration();
        $config->setMinimumConfidenceThreshold(90);
        $matcher = $this->makeMatcher(array('LOW' => 30.0), $config);

        $results = $matcher->matchTransaction(
            array(),
            array(array('partner_id' => 1, 'name' => 'LOW', 'account' => '1')),
            array(),
            array()
        );

        $this->assertCount(1, $results['supplier']);
        $this->assertNull($results['best_match']);
    }

    public function testEtransferHintPrefersCustomerEvenWhenSupplierScoresHigher(): void
    {
        $matcher = $this->makeMatcher(array('CUST' => 20.0, 'SUP' => 30.0));

        $results = $matcher->matchTransaction(
            array('memo' => 'E-TRANSFER;ACME;1', 'memo_consistency_hint' => 'customer'),
            array(array('partner_id' => 1, 'name' => 'SUP', 'account' => '1')),
            array(array('partner_id' => 2, 'name' => 'CUST', 'account' => '2')),
            array()
        );

        $this->assertSame(2, $results['best_match']->getPartnerId());
    }

    public function testEtransferHintPrefersSupplier(): void
    {
        $matcher = $this->makeMatcher(array('CUST' => 20.0, 'SUP' => 30.0));

        $results = $matcher->matchTransaction(
            array('memo' => 'ETRANSFER ACME', 'memo_consistency_hint' => 'supplier'),
            array(array('partner_id' => 1, 'name' => 'SUP', 'account' => '1')),
            array(array('partner_id' => 2, 'name' => 'CUST', 'account' => '2')),
            array()
        );

        $this->assertSame(1, $results['best_match']->getPartnerId());
    }

    public function testEtransferWithoutHintPrefersCustomerConsistency(): void
    {
        $matcher = $this->makeMatcher(array(
            'C1' => 30.0,
            'C2' => 20.0,
            'S1' => 30.0,
        ));

        $results = $matcher->matchTransaction(
            array('memo' => 'INTERAC TRANSFER'),
            array(array('partner_id' => 1, 'name' => 'S1', 'account' => '1')),
            array(
                array('partner_id' => 2, 'name' => 'C1', 'account' => '2'),
                array('partner_id' => 3, 'name' => 'C2', 'account' => '3'),
            ),
            array()
        );

        $this->assertSame(2, $results['best_match']->getPartnerId());
    }

    public function testEtransferWithoutHintPrefersSupplierConsistency(): void
    {
        $matcher = $this->makeMatcher(array(
            'C1' => 10.0,
            'S1' => 30.0,
            'S2' => 20.0,
        ));

        $results = $matcher->matchTransaction(
            array('memo' => 'E-TRANSFER ACME'),
            array(
                array('partner_id' => 1, 'name' => 'S1', 'account' => '1'),
                array('partner_id' => 2, 'name' => 'S2', 'account' => '2'),
            ),
            array(array('partner_id' => 3, 'name' => 'C1', 'account' => '3')),
            array()
        );

        $this->assertSame(1, $results['best_match']->getPartnerId());
    }

    public function testEtransferWithCustomerHintButNoCustomersFallsBackToSupplier(): void
    {
        $matcher = $this->makeMatcher(array('SUP' => 30.0));

        $results = $matcher->matchTransaction(
            array('memo' => 'E-TRANSFER ACME', 'memo_consistency_hint' => 'customer'),
            array(array('partner_id' => 1, 'name' => 'SUP', 'account' => '1')),
            array(),
            array()
        );

        $this->assertSame(1, $results['best_match']->getPartnerId());
    }

    public function testEtransferWithSupplierHintButNoSuppliersFallsBackToCustomer(): void
    {
        $matcher = $this->makeMatcher(array('CUST' => 30.0));

        $results = $matcher->matchTransaction(
            array('memo' => 'E-TRANSFER ACME', 'memo_consistency_hint' => 'supplier'),
            array(),
            array(array('partner_id' => 1, 'name' => 'CUST', 'account' => '1')),
            array()
        );

        $this->assertSame(1, $results['best_match']->getPartnerId());
    }

    public function testInvalidHintFallsBackToTypePreference(): void
    {
        $matcher = $this->makeMatcher(array('CUST' => 30.0, 'SUP' => 20.0));

        $results = $matcher->matchTransaction(
            array('memo' => 'E-TRANSFER ACME', 'memo_consistency_hint' => 'other'),
            array(array('partner_id' => 1, 'name' => 'SUP', 'account' => '1')),
            array(array('partner_id' => 2, 'name' => 'CUST', 'account' => '2')),
            array()
        );

        $this->assertSame(2, $results['best_match']->getPartnerId());
    }

    public function testIsEtransferMemoBranches(): void
    {
        $matcher = $this->makeMatcher(array());
        $method = new \ReflectionMethod(TransactionPartnerMatcher::class, 'isEtransferMemo');
        $method->setAccessible(true);

        $this->assertFalse($method->invoke($matcher, array()));
        $this->assertFalse($method->invoke($matcher, array('memo' => '')));
        $this->assertTrue($method->invoke($matcher, array('memo' => 'E-TRANSFER ACME')));
        $this->assertTrue($method->invoke($matcher, array('memo' => 'ETRANSFER ACME')));
        $this->assertTrue($method->invoke($matcher, array('description' => 'INTERAC ACME')));
        $this->assertFalse($method->invoke($matcher, array('memo' => 'ORDINARY')));
    }

    public function testSelectTypePreferredBestBranches(): void
    {
        $matcher = $this->makeMatcher(array());
        $method = new \ReflectionMethod(TransactionPartnerMatcher::class, 'selectTypePreferredBest');
        $method->setAccessible(true);

        $customer = new TransactionMatchResult(1, 'C', 80.0, 'customer');
        $supplier = new TransactionMatchResult(2, 'S', 90.0, 'supplier');

        $this->assertNull($method->invoke($matcher, array(), array()));
        $this->assertSame($supplier, $method->invoke($matcher, array(), array($supplier)));
        $this->assertSame($customer, $method->invoke($matcher, array($customer), array()));
        $this->assertSame($supplier, $method->invoke($matcher, array($customer), array($supplier)));
    }

    public function testSelectHintPreferredBestBranches(): void
    {
        $matcher = $this->makeMatcher(array());
        $method = new \ReflectionMethod(TransactionPartnerMatcher::class, 'selectHintPreferredBest');
        $method->setAccessible(true);

        $customer = new TransactionMatchResult(1, 'C', 80.0, 'customer');
        $supplier = new TransactionMatchResult(2, 'S', 90.0, 'supplier');

        $this->assertSame($customer, $method->invoke($matcher, array('memo_consistency_hint' => 'customer'), array($customer), array()));
        $this->assertSame($supplier, $method->invoke($matcher, array('memo_consistency_hint' => 'supplier'), array(), array($supplier)));
        $this->assertNull($method->invoke($matcher, array(), array(), array()));
        $this->assertNull($method->invoke($matcher, array('memo_consistency_hint' => 'other'), array($customer), array($supplier)));
        $this->assertNull($method->invoke($matcher, array('memo_consistency_hint' => 'customer'), array(), array($supplier)));
    }

    public function testCalculateConsistencyScoreBranches(): void
    {
        $matcher = $this->makeMatcher(array());
        $method = new \ReflectionMethod(TransactionPartnerMatcher::class, 'calculateConsistencyScore');
        $method->setAccessible(true);

        $this->assertSame(0.0, $method->invoke($matcher, array()));
        $this->assertSame(
            5.0,
            $method->invoke($matcher, array(new \stdClass()))
        );
        $this->assertSame(
            140.0,
            $method->invoke($matcher, array(new TransactionMatchResult(1, 'A', 100.0, 'supplier')))
        );
    }

    public function testSetPartnerTypeConstants(): void
    {
        $matcher = $this->makeMatcher(array());
        $matcher->setPartnerTypeConstants(10, 20, 30);

        $method = new \ReflectionMethod(TransactionPartnerMatcher::class, 'isEtransferMemo');
        $method->setAccessible(true);
        $this->assertTrue($method->invoke($matcher, array('memo' => 'E-TRANSFER')));
    }

    private function makeMatcher(array $scoresByPartnerName, ?SupplierMatchingConfiguration $config = null): TransactionPartnerMatcher
    {
        $engine = new ScoringRuleEngine();
        $engine->register(new PartnerMapRule($scoresByPartnerName));

        if ($config === null) {
            $config = new SupplierMatchingConfiguration();
            $config->setMinimumConfidenceThreshold(10);
        }

        return new TransactionPartnerMatcher($engine, $config);
    }
}

class PartnerMapRule implements ScoringRule
{
    private $scores;

    public function __construct(array $scores)
    {
        $this->scores = $scores;
    }

    public function calculateScore(array $transaction, SupplierCandidate $match): float
    {
        return $this->scores[$match->getPartnerName()] ?? 0.0;
    }

    public function getName(): string
    {
        return 'PartnerMapRule';
    }

    public function getMaxBoost(): float
    {
        return 100.0;
    }

    public function getMinReduction(): float
    {
        return -100.0;
    }
}

class ZeroScoreAdapter extends GenericMatcherAdapter
{
    public function scoreCandidates(array $transaction, array $candidates): array
    {
        return array(
            array('id' => 1, 'name' => 'ZERO', 'score' => 0.0),
            array('id' => 2, 'name' => 'KEEP', 'score' => 30.0),
        );
    }
}
