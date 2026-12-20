<?php

namespace Ksfraser\FaBankImport\Application\Partner;

use Ksfraser\Application\Config\Config;

/**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006

 * Scoring Engine Service
 * 
 * Implements 6-factor partner matching score calculation:
 * - Substring: Full phrase match in description (+100)
 * - Keyword: Individual keyword matches (+10 each)
 * - Account: Transaction account matches pattern account (+80)
 * - Occurrence: Diminishing returns for repeated patterns (×0.5-1.0)
 * - Recency: Exponential decay over time (×0.5-1.0)
 * - Clustering: Bonus for account clusters (×0.2+)
 * 
 * Formula: (substring + keyword + account) × occurrence × recency × clustering
 * 
 * @author Kevin Fraser
 * @since 2.1.0
 */
class ScoringEngine
{
    private const SUBSTRING_WEIGHT = 100;
    private const KEYWORD_WEIGHT = 10;
    private const ACCOUNT_WEIGHT = 80;
    
    /**
     * Recency half-life in days
     * After 365 days, decay = 0.5
     */
    private const RECENCY_HALF_LIFE_DAYS = 365;

    /**
     * Per-partner-type clustering factors.
     * Accounts that appear in fewer partner clusters should score higher
     * to differentiate them; the base factor is scaled by partner type.
     * @var array<string, float>
     */
    private const CLUSTERING_FACTORS = [
        'supplier' => 0.3,
        'customer' => 0.2,
        'quick_entry' => 0.1,
    ];

    private const DEFAULT_CLUSTERING_FACTOR = 0.2;
    
    /**
     * Category weight for scoring. When a transaction's category matches
     * a category that has been frequently assigned to a partner, the
     * keyword match score is boosted by this factor.
     * @var float
     */
    private const CATEGORY_WEIGHT = 1.5;
    
    /**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Calculate substring match score
     * 
     * Returns 100 if pattern appears (case-insensitive) anywhere in text, 0 otherwise
     * 
     * @param string $text Full description to search
     * @param string $pattern Pattern to look for
     * @return float 100 if match, 0 otherwise
     */
    public function calculateSubstringScore(string $text, string $pattern): float
    {
        if (stripos($text, $pattern) !== false) {
            return self::SUBSTRING_WEIGHT;
        }
        return 0;
    }
    
    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Calculate keyword match score
     * 
     * Scores each matched keyword by its computed weight (field_weight × position_weight)
     * read from Config. Defaults to field=1.0, position=1.0 when not configured.
     * 
     * @param Keyword[] $keywords       Search keywords
     * @param Keyword[] $patternKeywords Pattern keywords to match against
     * @return float Sum of matched keyword weights
     */
    public function calculateKeywordScore(array $keywords, array $patternKeywords): float
    {
        $config = Config::getInstance();
        $fieldWeights = $config->get('keyword_weights.fields', [
            'merchant' => 2.0,
            'category' => 1.5,
            'memo' => 1.0,
            'account' => 1.0,
            'title' => 1.0,
            'default' => 1.0,
        ]);
        $positionWeights = $config->get('keyword_weights.positions', [
            0 => 2.0,
            1 => 1.5,
            'default' => 1.0,
        ]);

        // Build a lookup of pattern keyword words (lowercased) for fast matching
        $patternWords = [];
        foreach ($patternKeywords as $pk) {
            $patternWords[strtolower($pk->word)] = true;
        }

        $score = 0.0;
        foreach ($keywords as $kw) {
            if (isset($patternWords[strtolower($kw->word)])) {
                // Resolve field weight
                $fieldWeight = 1.0;
                if ($kw->field !== null && isset($fieldWeights[$kw->field])) {
                    $fieldWeight = (float) $fieldWeights[$kw->field];
                } elseif (isset($fieldWeights['default'])) {
                    $fieldWeight = (float) $fieldWeights['default'];
                }

                // Resolve position weight
                $positionWeight = 1.0;
                if ($kw->position !== null && isset($positionWeights[$kw->position])) {
                    $positionWeight = (float) $positionWeights[$kw->position];
                } elseif (isset($positionWeights['default'])) {
                    $positionWeight = (float) $positionWeights['default'];
                }

                $score += $fieldWeight * $positionWeight * self::KEYWORD_WEIGHT;
            }
        }

        return $score;
    }
    
    /**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Calculate account match score
     * 
     * Returns 80 if transaction account appears in pattern's known accounts
     * 
     * @param string $accountNumber Transaction account
     * @param array $patternAccounts Accounts associated with this pattern
     * @return float 80 if match, 0 otherwise
     */
    public function calculateAccountScore(string $accountNumber, array $patternAccounts): float
    {
        return in_array($accountNumber, $patternAccounts, true) ? self::ACCOUNT_WEIGHT : 0;
    }
    
    /**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Calculate occurrence multiplier
     * 
     * Diminishing returns: first match=1.0, heavily-matched=0.5+
     * Used to prefer patterns that are more consistently matched
     * 
     * Formula: 1 / sqrt(occurrenceCount) with floor of 0.5
     * 
     * @param int $occurrenceCount How many times this pattern has been matched
     * @return float Multiplier 0.5-1.0
     */
    public function calculateOccurrenceMultiplier(int $occurrenceCount): float
    {
        if ($occurrenceCount <= 0) {
            return 1.0;
        }
        
        // Diminishing returns but no lower than 0.5
        return max(0.5, 1.0 / sqrt($occurrenceCount));
    }
    
    /**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Calculate recency multiplier
     * 
     * Exponential decay: recent matches score higher, old matches score lower
     * Half-life is RECENCY_HALF_LIFE_DAYS (365 days)
     * 
     * Formula: 2^(-days / 365)
     * - 0 days old = 1.0 (max)
     * - 365 days old = 0.5 (half-life)
     * - 730 days old = 0.25
     * - Never below 0.0
     * 
     * @param \DateTime $lastMatched When pattern was last matched
     * @param ?\DateTime $now Current time (default: now)
     * @return float Multiplier 0.0-1.0
     */
    public function calculateRecencyMultiplier(\DateTime $lastMatched, ?\DateTime $now = null): float
    {
        $now = $now ?? new \DateTime();
        $days = $lastMatched->diff($now)->days;
        
        // Exponential decay: 2^(-days / half-life)
        $multiplier = pow(2, -$days / self::RECENCY_HALF_LIFE_DAYS);
        
        return max(0.0, min(1.0, $multiplier));
    }
    
    /**
     * Calculate clustering bonus
     * 
     * Accounts that appear in multiple transactions (clusters) should have
     * higher weight to differentiate them. The bonus is larger for accounts
     * used by fewer distinct partners (smaller cluster size).
     * 
     * The factor is configurable per partner type:
     * - supplier: 0.3
     * - customer: 0.2 (default)
     * - quick_entry: 0.1
     * 
     * Formula: 1.0 + (factor / clusterSize)
     * - Single occurrence (clusterSize=1) with supplier factor = 1.3
     * - Two occurrences with supplier factor = 1.15
     * 
     * @param string $account Account number
     * @param int $clusterSize How many different patterns use this account
     * @param string $partnerType Partner type key (supplier, customer, quick_entry, ...)
     * @return float Multiplier 1.0+
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     */
    public function calculateClusteringBonus(string $account, int $clusterSize, string $partnerType = 'customer'): float
    {
        if ($clusterSize <= 0) {
            $clusterSize = 1;
        }

        $factor = self::CLUSTERING_FACTORS[$partnerType] ?? self::DEFAULT_CLUSTERING_FACTOR;

        return 1.0 + ($factor / $clusterSize);
    }

    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Calculate category match score
     * 
     * When a transaction's category matches a category that has been
     * frequently assigned to a partner, the keyword match score is boosted.
     * The boost is proportional to how frequently that category has been
     * assigned to this partner relative to the partner's total category
     * assignments.
     * 
     * Formula: 1.0 + (categoryOccurrence / partnerTotalOccurrences) * CATEGORY_WEIGHT
     * 
     * @param string $transactionCategory The category of the transaction being scored
     * @param array $partnerCategoryTallies Array of [category => occurrence_count]
     * @return float Multiplier 1.0+
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     */
    public function calculateCategoryScore(string $transactionCategory, array $partnerCategoryTallies): float
    {
        if (empty($partnerCategoryTallies) || $transactionCategory === '') {
            return 1.0;
        }

        $totalOccurrences = array_sum($partnerCategoryTallies);
        if ($totalOccurrences <= 0) {
            return 1.0;
        }

        $categoryOccurrence = $partnerCategoryTallies[$transactionCategory] ?? 0;
        if ($categoryOccurrence <= 0) {
            return 1.0;
        }

        $ratio = $categoryOccurrence / $totalOccurrences;
        return 1.0 + ($ratio * self::CATEGORY_WEIGHT);
    }

    /**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Calculate combined score from all factors
     * 
     * Applies scoring formula:
     * (substring + keyword + account) × occurrence × recency × clustering
     * 
     * @param array $factors Scoring factors [
     *     'substring' => float,
     *     'keyword' => float,
     *     'account' => float,
     *     'occurrence' => float (multiplier),
     *     'recency' => float (multiplier),
     *     'clustering' => float (multiplier)
     * ]
     * @return float Combined score
     */
    public function calculateCombinedScore(array $factors): float
    {
        // Sum base factors
        $base = ($factors['substring'] ?? 0) +
                ($factors['keyword'] ?? 0) +
                ($factors['account'] ?? 0);
        
        if ($base === 0) {
            return 0.0;
        }
        
        // Apply multipliers (default to 1.0 if not provided)
        $multiplier = ($factors['occurrence'] ?? 1.0) *
                      ($factors['recency'] ?? 1.0) *
                      ($factors['clustering'] ?? 1.0) *
                      ($factors['category'] ?? 1.0);
        
        return $base * $multiplier;
    }
}
