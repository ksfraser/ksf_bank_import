<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Services;

require_once __DIR__ . '/Support/ValueKeyword.php';
require_once __DIR__ . '/Support/MatchFixtures.php';

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Services\ConfidenceEnhancer;
use Ksfraser\FaBankImport\Services\Scoring\ScoringRule;
use Ksfraser\FaBankImport\Services\Scoring\ScoringRuleEngine;
use Ksfraser\FaBankImport\Services\Scoring\SupplierCandidate;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\Services\Support\MatchFixtures;

class ConfidenceEnhancerTest extends TestCase
{
    use MatchFixtures;

    public function testEnhanceReturnsEveryField(): void
    {
        $engine = new ScoringRuleEngine();
        $engine->register(new EnhancerStubRule('FixedRule', 11.0, 11.0, 0.0));
        $enhancer = new ConfidenceEnhancer($engine);

        $result = $enhancer->enhance($this->makeKeywordMatch(), array('memo' => 'ACME'));

        $this->assertSame(array('acme'), $result['matched_keywords']);
        $this->assertSame(1, $result['keyword_count']);
        $this->assertSame(80.0, $result['original_confidence']);
        $this->assertSame(11.0, $result['context_adjustment']);
        $this->assertSame(91.0, $result['adjusted_confidence']);
        $this->assertSame(11.0, $result['confidence_change']);
        $this->assertTrue($result['auto_match']);
        $this->assertSame(1, $result['partner_id']);
        $this->assertSame(1, $result['partner_type']);
        $this->assertSame('ACME CORP', $result['partner_name']);
        $this->assertArrayHasKey('rules', $result['breakdown']);
        $this->assertArrayHasKey('clamped', $result['breakdown']);
    }

    public function testEnhanceMultipleSortsByAdjustedConfidence(): void
    {
        $engine = new ScoringRuleEngine();
        $engine->register(new EnhancerStubRule('FixedRule', 0.0, 1.0, 0.0));
        $enhancer = new ConfidenceEnhancer($engine);

        $result = $enhancer->enhanceMultiple(array(
            $this->makeKeywordMatch(1, 1, 10, 'LOW', array('low'), 10, 10.0, 60.0, 60.0),
            $this->makeKeywordMatch(2, 2, 20, 'HIGH', array('high'), 10, 10.0, 90.0, 90.0),
        ), array());

        $this->assertCount(2, $result);
        $this->assertSame(2, $result[0]['partner_id']);
        $this->assertSame(1, $result[1]['partner_id']);
    }

    public function testGetBestMatchHandlesEmptyAndPopulatedLists(): void
    {
        $enhancer = new ConfidenceEnhancer(new ScoringRuleEngine());

        $this->assertNull($enhancer->getBestMatch(array(), array()));

        $best = $enhancer->getBestMatch(array(
            $this->makeKeywordMatch(1, 1, 10, 'LOW', array('low'), 10, 10.0, 50.0, 50.0),
            $this->makeKeywordMatch(2, 2, 20, 'HIGH', array('high'), 10, 10.0, 90.0, 90.0),
        ), array());

        $this->assertIsArray($best);
        $this->assertSame(2, $best['partner_id']);
    }

    public function testGetAutoMatchCandidatesFiltersBelowThreshold(): void
    {
        $enhancer = new ConfidenceEnhancer(new ScoringRuleEngine());

        $candidates = $enhancer->getAutoMatchCandidates(array(
            $this->makeKeywordMatch(1, 1, 10, 'LOW', array('low'), 10, 10.0, 70.0, 70.0),
            $this->makeKeywordMatch(2, 2, 20, 'HIGH', array('high'), 10, 10.0, 80.0, 80.0),
        ), array());

        $this->assertCount(1, $candidates);
        $this->assertSame(2, $candidates[0]['partner_id']);
    }

    public function testApplyConfidenceAdjustmentClampsHigh(): void
    {
        $enhancer = new ConfidenceEnhancer(new ScoringRuleEngine());
        $method = new \ReflectionMethod(ConfidenceEnhancer::class, 'applyConfidenceAdjustment');
        $method->setAccessible(true);

        $this->assertSame(100.0, $method->invoke($enhancer, 95.0, 50.0));
    }

    public function testApplyConfidenceAdjustmentClampsLow(): void
    {
        $enhancer = new ConfidenceEnhancer(new ScoringRuleEngine());
        $method = new \ReflectionMethod(ConfidenceEnhancer::class, 'applyConfidenceAdjustment');
        $method->setAccessible(true);

        $this->assertSame(0.0, $method->invoke($enhancer, 5.0, -50.0));
    }
}

class EnhancerStubRule implements ScoringRule
{
    private $name;
    private $score;
    private $maxBoost;
    private $minReduction;

    public function __construct(string $name, float $score, float $maxBoost, float $minReduction)
    {
        $this->name = $name;
        $this->score = $score;
        $this->maxBoost = $maxBoost;
        $this->minReduction = $minReduction;
    }

    public function calculateScore(array $transaction, SupplierCandidate $match): float
    {
        return $this->score;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getMaxBoost(): float
    {
        return $this->maxBoost;
    }

    public function getMinReduction(): float
    {
        return $this->minReduction;
    }
}
