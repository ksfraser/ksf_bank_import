<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Services;

require_once __DIR__ . '/Support/ValueKeyword.php';
require_once __DIR__ . '/Support/MatchFixtures.php';

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Services\Scoring\ScoringRule;
use Ksfraser\FaBankImport\Services\Scoring\ScoringRuleEngine;
use Ksfraser\FaBankImport\Services\Scoring\SupplierCandidate;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\Services\Support\MatchFixtures;

class ScoringRuleEngineTest extends TestCase
{
    use MatchFixtures;

    public function testRegisterWeightsAndTotals(): void
    {
        $engine = new ScoringRuleEngine();
        $engine->register(new StubScoringRule('PosRule', 5.0, 5.0, 0.0), 2.0);
        $engine->register(new StubScoringRule('NegRule', -5.0, 3.0, -2.0));

        $this->assertSame(2, $engine->getRuleCount());
        $this->assertSame(2.0, $engine->getRuleWeight('PosRule'));
        $this->assertSame(1.0, $engine->getRuleWeight('NegRule'));
        $this->assertSame(0.0, $engine->getRuleWeight('MissingRule'));
        $this->assertSame(array('PosRule' => 2.0, 'NegRule' => 1.0), $engine->getRuleWeights());
        $this->assertSame(13.0, $engine->getMaxPossibleBoost());
        $this->assertSame(-2.0, $engine->getMaxPossibleReduction());
    }

    public function testRegisterRejectsNonPositiveWeight(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ScoringRuleEngine())->register(new StubScoringRule('Zero', 1.0, 1.0, 0.0), 0.0);
    }

    public function testRegisterRejectsNegativeWeight(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ScoringRuleEngine())->register(new StubScoringRule('Negative', 1.0, 1.0, 0.0), -1.0);
    }

    public function testCalculateAdjustmentBreakdownAndFormatting(): void
    {
        $engine = new ScoringRuleEngine();
        $engine->register(new StubScoringRule('PosRule', 5.0, 5.0, 0.0), 2.0);
        $engine->register(new StubScoringRule('NegRule', -5.0, 3.0, -5.0));
        $engine->register(new StubScoringRule('ZeroRule', 0.0, 1.0, 0.0));

        $adjustment = $engine->calculateAdjustment(array(), $this->makeCandidate());

        $this->assertSame(5.0, $adjustment);

        $breakdown = $engine->getScoreBreakdown();
        $this->assertSame(
            array('raw_score' => 5.0, 'weight' => 2.0, 'weighted_score' => 10.0),
            $breakdown['rules']['PosRule']
        );
        $this->assertSame(
            array('raw_score' => -5.0, 'weight' => 1.0, 'weighted_score' => -5.0),
            $breakdown['rules']['NegRule']
        );
        $this->assertSame(
            array('raw_score' => 0.0, 'weight' => 1.0, 'weighted_score' => 0.0),
            $breakdown['rules']['ZeroRule']
        );
        $this->assertSame(0.0, $breakdown['total_raw']);
        $this->assertSame(5.0, $breakdown['total_weighted']);
        $this->assertSame(5.0, $breakdown['clamped']);
        $this->assertCount(3, $breakdown['calculation']);

        $details = $engine->getScoreDetails();
        $this->assertSame(3, count($details['rules']));
        $this->assertSame(0.0, $details['total_raw']);
        $this->assertSame(5.0, $details['total_weighted']);
        $this->assertSame(5.0, $details['clamped']);
        $this->assertSame($breakdown['calculation'], $details['calculation_parts']);
    }

    public function testPositiveFormulaFormatting(): void
    {
        $engine = new ScoringRuleEngine();
        $engine->register(new StubScoringRule('PosRule', 5.0, 5.0, 0.0), 2.0);
        $engine->register(new StubScoringRule('ZeroRule', 0.0, 1.0, 0.0));

        $engine->calculateAdjustment(array(), $this->makeCandidate());

        $this->assertSame('PosRule(+10)+ZeroRule(0)=+10', $engine->formatScoreDetails());
    }

    public function testNegativeFormulaHitsPhp81AbsTypeError(): void
    {
        $engine = new ScoringRuleEngine();
        $engine->register(new StubScoringRule('NegRule', -5.0, 1.0, -5.0));
        $engine->calculateAdjustment(array(), $this->makeCandidate());

        $this->expectException(\TypeError::class);
        $engine->formatScoreDetails();
    }

    public function testCalculateAdjustmentWithBreakdownReturnsEverything(): void
    {
        $engine = new ScoringRuleEngine();
        $engine->register(new StubScoringRule('DecRule', 1.5, 2.0, 0.0));

        $result = $engine->calculateAdjustmentWithBreakdown(array(), $this->makeCandidate());

        $this->assertSame(1.5, $result['adjustment']);
        $this->assertSame(1.5, $result['breakdown']['clamped']);
        $this->assertSame('DecRule(+1.5)=+1.5', $result['score_formula']);
    }

    public function testClampingBounds(): void
    {
        $positive = new ScoringRuleEngine();
        $positive->register(new StubScoringRule('Huge', 500.0, 500.0, 0.0));
        $this->assertSame(30.0, $positive->calculateAdjustment(array(), $this->makeCandidate()));
        $this->assertEquals(30.0, $positive->getScoreBreakdown()['clamped']);

        $negative = new ScoringRuleEngine();
        $negative->register(new StubScoringRule('Tiny', -500.0, 0.0, -500.0));
        $this->assertSame(-100.0, $negative->calculateAdjustment(array(), $this->makeCandidate()));
        $this->assertEquals(-100.0, $negative->getScoreBreakdown()['clamped']);
    }

    public function testNoAdjustmentsFormatting(): void
    {
        $engine = new ScoringRuleEngine();

        $this->assertSame('no_adjustments=0', $engine->formatScoreDetails());
    }

    public function testScoreDetailsDefaultsBeforeCalculation(): void
    {
        $engine = new ScoringRuleEngine();

        $this->assertSame(array(), $engine->getScoreBreakdown());
        $this->assertSame(
            array(
                'rules' => array(),
                'calculation_parts' => array(),
                'total_raw' => 0.0,
                'total_weighted' => 0.0,
                'clamped' => 0.0,
            ),
            $engine->getScoreDetails()
        );
        $this->assertSame('no_adjustments=0', $engine->formatScoreDetails());
    }

    public function testMalformedCalculationPartUsesFallback(): void
    {
        $engine = new ScoringRuleEngine();
        $breakdown = array(
            'rules' => array(),
            'calculation' => array('Bad(-x)'),
            'total_raw' => 0.0,
            'total_weighted' => 0.0,
            'clamped' => 0.0,
        );

        $reflection = new \ReflectionProperty(ScoringRuleEngine::class, 'lastBreakdown');
        $reflection->setAccessible(true);
        $reflection->setValue($engine, $breakdown);

        $this->assertSame('Bad(-x)=0', $engine->formatScoreDetails());
    }

    public function testResetClearsEverything(): void
    {
        $engine = new ScoringRuleEngine();
        $engine->register(new StubScoringRule('PosRule', 5.0, 5.0, 0.0));
        $engine->calculateAdjustment(array(), $this->makeCandidate());

        $this->assertSame($engine, $engine->reset());
        $this->assertSame(0, $engine->getRuleCount());
        $this->assertSame(array(), $engine->getRuleWeights());
        $this->assertSame(array(), $engine->getScoreBreakdown());
        $this->assertSame(0.0, $engine->getMaxPossibleBoost());
        $this->assertSame(0.0, $engine->getMaxPossibleReduction());
    }
}

class StubScoringRule implements ScoringRule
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
