<?php

namespace Ksfraser\FaBankImport\Tests\Application\Partner;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Application\Partner\ScoringEngine;
use Ksfraser\FaBankImport\Application\Partner\Keyword;
use Ksfraser\Application\Config\Config;

/**
 * Unit tests for ScoringEngine service
 * 
 * Tests 6-factor scoring algorithm:
 * - Substring matching (+100)
 * - Keyword matching (+10 per match)
 * - Account matching (+80)
 * - Occurrence multiplier (×0.5-1.0)
 * - Recency multiplier (×0.5-1.0)
 * - Clustering bonus (×0.2-infinity)
 * 
 * @author Kevin Fraser
 * @since 2.1.0
 */
class ScoringEngineTest extends TestCase
{
    private ScoringEngine $engine;
    
    protected function setUp(): void
    {
        $this->engine = new ScoringEngine();
        // Reset config to defaults for each test
        $config = Config::getInstance();
        $config->set('keyword_weights.fields', [
            'merchant' => 2.0,
            'category' => 1.5,
            'memo' => 1.0,
            'account' => 1.0,
            'title' => 1.0,
            'default' => 1.0,
        ]);
        $config->set('keyword_weights.positions', [
            0 => 2.0,
            1 => 1.5,
            'default' => 1.0,
        ]);
    }
    
    /**
     * Test substring match scores +100
     */
    public function test_substring_match_scores_high(): void
    {
        $score = $this->engine->calculateSubstringScore(
            text: "Pre-Auth Debit; Bank",
            pattern: "Pre-Auth"
        );
        
        $this->assertEquals(100, $score);
    }
    
    /**
     * Test substring no-match scores 0
     */
    public function test_substring_no_match(): void
    {
        $score = $this->engine->calculateSubstringScore(
            text: "Something Else",
            pattern: "Pre-Auth"
        );
        
        $this->assertEquals(0, $score);
    }
    
    /**
     * Test substring match is case-insensitive
     */
    public function test_substring_match_case_insensitive(): void
    {
        $score1 = $this->engine->calculateSubstringScore("pre-auth", "Pre-Auth");
        $score2 = $this->engine->calculateSubstringScore("PRE-AUTH", "pre-auth");
        
        $this->assertEquals(100, $score1);
        $this->assertEquals(100, $score2);
    }
    
    /**
     * Test keyword matching scores based on match count
     */
    public function test_keyword_match_scoring(): void
    {
        $keywords = [
            new Keyword('Pre-Auth'),
            new Keyword('Debit'),
            new Keyword('Bank'),
        ];
        $patternKeywords = [
            new Keyword('Pre-Auth'),
            new Keyword('Debit'),
            new Keyword('Card'),
        ];

        $score = $this->engine->calculateKeywordScore($keywords, $patternKeywords);

        // 2 matches (Pre-Auth, Debit), each with default weight 1.0 × KEYWORD_WEIGHT = 20.0
        $this->assertEqualsWithDelta(20.0, $score, 0.001);
    }

    /**
     * Test keyword no-match scores 0
     */
    public function test_keyword_no_match(): void
    {
        $keywords = [
            new Keyword('Debit'),
            new Keyword('Bank'),
        ];
        $patternKeywords = [
            new Keyword('Credit'),
            new Keyword('Card'),
        ];

        $score = $this->engine->calculateKeywordScore($keywords, $patternKeywords);

        $this->assertEquals(0.0, $score);
    }

    /**
     * Test keyword field weighting: merchant field scores higher than memo
     */
    public function test_keyword_field_weighting(): void
    {
        // Set field weights: merchant=2.0, memo=1.0
        Config::getInstance()->set('keyword_weights.fields.merchant', 2.0);
        Config::getInstance()->set('keyword_weights.fields.memo', 1.0);
        Config::getInstance()->set('keyword_weights.fields.default', 1.0);
        Config::getInstance()->set('keyword_weights.positions.0', 1.0);
        Config::getInstance()->set('keyword_weights.positions.default', 1.0);

        $keywords = [
            new Keyword('Pre-Auth', 'merchant'),  // weight = 2.0 × 1.0
            new Keyword('Debit', 'memo'),         // weight = 1.0 × 1.0
        ];
        $patternKeywords = [
            new Keyword('Pre-Auth'),
            new Keyword('Debit'),
        ];

        $score = $this->engine->calculateKeywordScore($keywords, $patternKeywords);

        // Both match: 2.0 × 1.0 + 1.0 × 1.0 = 3.0 weighted units × KEYWORD_WEIGHT = 30.0
        $this->assertEqualsWithDelta(30.0, $score, 0.001);
    }

    /**
     * Test keyword position weighting: first word scores higher
     */
    public function test_keyword_position_weighting(): void
    {
        // Set position weights: position 0 = 2.0, position 1 = 1.0
        Config::getInstance()->set('keyword_weights.fields.default', 1.0);
        Config::getInstance()->set('keyword_weights.positions.0', 2.0);
        Config::getInstance()->set('keyword_weights.positions.1', 1.0);
        Config::getInstance()->set('keyword_weights.positions.default', 1.0);

        $keywords = [
            new Keyword('First', null, 0),   // weight = 1.0 × 2.0
            new Keyword('Second', null, 1),  // weight = 1.0 × 1.0
        ];
        $patternKeywords = [
            new Keyword('First'),
            new Keyword('Second'),
        ];

        $score = $this->engine->calculateKeywordScore($keywords, $patternKeywords);

        // Both match: 1.0 × 2.0 + 1.0 × 1.0 = 3.0 weighted units × KEYWORD_WEIGHT = 30.0
        $this->assertEqualsWithDelta(30.0, $score, 0.001);
    }

    /**
     * Test keyword field weighting with default fallback for unknown field
     */
    public function test_keyword_field_weighting_default_fallback(): void
    {
        Config::getInstance()->set('keyword_weights.fields.default', 1.5);
        Config::getInstance()->set('keyword_weights.positions.default', 1.0);

        $keywords = [
            new Keyword('Pre-Auth', 'unknown_field'),  // not in config, uses default 1.5
        ];
        $patternKeywords = [
            new Keyword('Pre-Auth'),
        ];

        $score = $this->engine->calculateKeywordScore($keywords, $patternKeywords);

        // weight = 1.5 × 1.0 = 1.5 weighted units × KEYWORD_WEIGHT = 15.0
        $this->assertEqualsWithDelta(15.0, $score, 0.001);
    }
    
    /**
     * Test account match scores +80
     */
    public function test_account_match_scores_high(): void
    {
        $score = $this->engine->calculateAccountScore(
            accountNumber: '4567',
            patternAccounts: ['4567', '4568']
        );
        
        $this->assertEquals(80, $score);
    }
    
    /**
     * Test account no-match scores 0
     */
    public function test_account_no_match(): void
    {
        $score = $this->engine->calculateAccountScore(
            accountNumber: '9999',
            patternAccounts: ['4567', '4568']
        );
        
        $this->assertEquals(0, $score);
    }
    
    /**
     * Test occurrence multiplier: diminishing returns
     */
    public function test_occurrence_multiplier_diminishes(): void
    {
        $mult0 = $this->engine->calculateOccurrenceMultiplier(0);
        $mult4 = $this->engine->calculateOccurrenceMultiplier(4);
        $mult100 = $this->engine->calculateOccurrenceMultiplier(100);
        
        // New match or first occurrence = 1.0
        $this->assertEquals(1.0, $mult0);
        
        // Four occurrences = 1/sqrt(4) = 0.5 (hits floor)
        $this->assertEquals(0.5, $mult4);
        
        // Many occurrences is still bounded at 0.5
        $this->assertEquals(0.5, $mult100);
    }
    
    /**
     * Test occurrence 0 returns 1.0
     */
    public function test_occurrence_zero_is_new(): void
    {
        $mult = $this->engine->calculateOccurrenceMultiplier(0);
        
        $this->assertEquals(1.0, $mult);
    }
    
    /**
     * Test recency multiplier: recent is higher
     */
    public function test_recency_decay_applies(): void
    {
        $now = new \DateTime('2026-04-15');
        $recent = new \DateTime('2026-04-14');      // 1 day old
        $old = new \DateTime('2025-04-15');         // 365 days old
        
        $multRecent = $this->engine->calculateRecencyMultiplier($recent, $now);
        $multOld = $this->engine->calculateRecencyMultiplier($old, $now);
        
        // Recent should be higher than old
        $this->assertGreaterThan($multOld, $multRecent);
        
        // Recent should be very high (close to 1.0)
        $this->assertGreaterThan(0.99, $multRecent);
        
        // After 365 days, should be around 0.5 (half-life)
        $this->assertEqualsWithDelta(0.5, $multOld, 0.05);
    }
    
    /**
     * Test clustering bonus increases score for clusters
     */
    public function test_clustering_bonus_for_groups(): void
    {
        $bonus1 = $this->engine->calculateClusteringBonus(account: '4567', clusterSize: 1);
        $bonus3 = $this->engine->calculateClusteringBonus(account: '4567', clusterSize: 3);
        $bonus5 = $this->engine->calculateClusteringBonus(account: '4567', clusterSize: 5);

        // Single occurrence = higher bonus
        // Multiple occurrences = lower bonus (diminishing)
        $this->assertGreaterThan($bonus3, $bonus1);
        $this->assertGreaterThan($bonus5, $bonus3);
    }

    /**
     * Test clustering bonus is configurable per partner type
     */
    public function test_clustering_bonus_per_partner_type(): void
    {
        $supplier = $this->engine->calculateClusteringBonus(account: '4567', clusterSize: 1, partnerType: 'supplier');
        $customer = $this->engine->calculateClusteringBonus(account: '4567', clusterSize: 1, partnerType: 'customer');
        $quickEntry = $this->engine->calculateClusteringBonus(account: '4567', clusterSize: 1, partnerType: 'quick_entry');

        // supplier factor 0.3 -> 1.3, customer 0.2 -> 1.2, quick_entry 0.1 -> 1.1
        $this->assertSame(1.3, $supplier);
        $this->assertSame(1.2, $customer);
        $this->assertSame(1.1, $quickEntry);

        $this->assertGreaterThan($customer, $supplier);
        $this->assertGreaterThan($quickEntry, $customer);
    }

    /**
     * Test clustering bonus defaults to customer factor when type omitted
     */
    public function test_clustering_bonus_defaults_to_customer_factor(): void
    {
        $withType = $this->engine->calculateClusteringBonus(account: '4567', clusterSize: 2, partnerType: 'customer');
        $withoutType = $this->engine->calculateClusteringBonus(account: '4567', clusterSize: 2);

        // Default (customer) factor 0.2 -> 1.0 + 0.2/2 = 1.1
        $this->assertSame(1.1, $withType);
        $this->assertSame($withType, $withoutType);
    }

    
    /**
     * Test combined score calculation
     */
    public function test_combined_score_with_all_factors(): void
    {
        $factors = [
            'substring' => 100,
            'keyword' => 20,
            'account' => 80,
            'occurrence' => 0.8,
            'recency' => 0.99,
            'clustering' => 1.2
        ];
        
        $score = $this->engine->calculateCombinedScore($factors);
        
        // Base = 100 + 20 + 80 = 200
        // Multipliers = 0.8 * 0.99 * 1.2 = 0.9504
        // Total ≈ 200 * 0.9504 = 190.08
        $this->assertEqualsWithDelta(200 * 0.8 * 0.99 * 1.2, $score, 0.01);
    }
    
    /**
     * Test combined score with missing factors defaults to 1.0
     */
    public function test_combined_score_defaults_missing_multipliers(): void
    {
        $factors = [
            'substring' => 100,
            'keyword' => 20,
            'account' => 80
            // No occurrence, recency, clustering
        ];
        
        $score = $this->engine->calculateCombinedScore($factors);
        
        // Should use defaults of 1.0 for missing multipliers
        $this->assertEquals(200, $score);
    }
}
