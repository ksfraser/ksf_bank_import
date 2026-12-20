<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Application\Partner;

use Ksfraser\FaBankImport\Contracts\PartnerRepository;
use Ksfraser\FaBankImport\Entity\PartnerEntity;
use Ksfraser\FaBankImport\Entity\PartnerMatchResult;
use Ksfraser\FaBankImport\Entity\PartnerType;
use Ksfraser\FaBankImport\Repository\PartnerDataRepositoryInterface;
use Ksfraser\FaBankImport\Repository\PartnerTransactionProviderInterface;

/**
 * @BABOK FR-PROC-002 | FR-PROC-014 | BR-PROC-001 | UAT-PROC-001

 * PartnerSearchService
 * 
 * Orchestrator that coordinates partner matching across multiple domain services.
 * This service is INDEPENDENT - it never depends on PROD code (pdata.inc, views, etc).
 * 
 * Responsibilities:
 * - Accept a search text and partner type
 * - Extract keywords using KeywordExtractor
 * - Retrieve candidate partners from PartnerRepository
 * - Score each candidate using ScoringEngine with all 6 factors
 * - Return ranked PartnerMatchResult[] (highest confidence first)
 * - Optionally auto-select best match if confidence > 75%
 * - Update partner on successful match (occurrence count, last matched timestamp)
 * 
 * This replaces:
 * - Direct calls to search_partner_keywords() in pdata.inc
 * - Ad-hoc search logic in build_partner_keyword_data.php
 * - Manual partner selection in views
 */
final class PartnerSearchService
{
    private const CONFIDENCE_THRESHOLD = 0.75; // 75% for auto-select

    /** * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function __construct(
        private readonly PartnerRepository $partnerRepository,
        private readonly KeywordExtractor $keywordExtractor,
        private readonly ScoringEngine $scoringEngine,
        private readonly PartnerDataRepositoryInterface $partnerDataRepository,
        private readonly ?PartnerTransactionProviderInterface $transactionProvider = null,
    ) {}

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Search for partners matching the given text.
     * 
     * Process:
     * 1. Extract keywords from search text
     * 2. Fetch all candidates of the given type from repository
     * 3. Score each candidate using 6-factor algorithm
     * 4. Sort by confidence descending
     * 5. Return top results as ranked PartnerMatchResult[]
     * 
     * @param string $searchText Transaction description, bank reference, etc.
     * @param PartnerType $partnerType The type of partners to search for
     * @param int $limit Maximum results to return (default: unlimited)
     * @param string|null $accountNumber Transaction bank account, when available
     * @return PartnerMatchResult[] Sorted by confidence (highest first)
     */
    public function search(
        string $searchText,
        PartnerType $partnerType,
        int $limit = 0,
        ?string $accountNumber = null,
        ?string $category = null
    ): array {
        // Early return: empty search text
        if (empty(trim($searchText))) {
            return [];
        }

        $searchTextTrimmed = trim($searchText);
        $accountNumber = $accountNumber !== null ? trim($accountNumber) : '';

        // Extract keywords from search text (combined fields, no specific field)
        $searchKeywords = $this->keywordExtractor->extract($searchTextTrimmed, null);

        // Fetch all candidate partners of this type
        $candidates = $this->partnerRepository->getByType($partnerType);

        $accountsByPartner = [];
        $clusterSize = 1;
        if ($accountNumber !== '' && $this->transactionProvider !== null) {
            $accountsByPartner = $this->groupAccountsByPartner(
                $this->transactionProvider->findPartnerAccountAssociations()
            );
            $clusterSize = $this->transactionProvider->countDistinctPartnersForAccount($accountNumber);
        }

        // Score each candidate and build results
        $results = [];
        foreach ($candidates as $candidate) {
            $candidateAccounts = $accountsByPartner[$this->partnerKey($candidate)] ?? [];
            $factors = $this->calculateFactors(
                $searchTextTrimmed,
                $searchKeywords,
                $candidate,
                $accountNumber,
                $candidateAccounts,
                $clusterSize,
                $partnerType->value,
                $category
            );
            $confidence = $this->calculateConfidence($factors);

            $results[] = new PartnerMatchResult(
                partner: $candidate,
                confidence: $confidence,
                factors: $factors,
            );
        }

        // Sort by confidence descending (highest first)
        usort($results, fn(PartnerMatchResult $a, PartnerMatchResult $b) =>
            $b->confidence() <=> $a->confidence()
        );

        // Apply limit if specified
        if ($limit > 0 && count($results) > $limit) {
            $results = array_slice($results, 0, $limit);
        }

        return $results;
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Automatically select the best matching partner if confidence is high enough.
     * 
     * If the top match has confidence >= 75%, this method will:
     * 1. Call search() to find candidates
     * 2. Check if top result meets threshold
     * 3. Update the partner (increment occurrence_count, update last_matched_ts)
     * 4. Return the PartnerMatchResult
     * 
     * If no match meets threshold, returns null (human review needed).
     * 
     * @param string $searchText Transaction description
     * @param PartnerType $partnerType Type of partner to auto-select
     * @param string|null $accountNumber Transaction bank account, when available
     * @return PartnerMatchResult|null Best match if confidence >= 75%, null otherwise
     */
    public function autoSelect(
        string $searchText,
        PartnerType $partnerType,
        ?string $accountNumber = null
    ): ?PartnerMatchResult {
        $results = $this->search($searchText, $partnerType, 1, $accountNumber);

        if (empty($results)) {
            return null;
        }

        $topMatch = $results[0];

        // Check if confidence meets auto-select threshold
        if ($topMatch->confidence() < self::CONFIDENCE_THRESHOLD) {
            return null;
        }

        // Update partner: increment occurrence count and update last matched timestamp
        $updatedPartner = new PartnerEntity(
            id: $topMatch->partner()->id(),
            name: $topMatch->partner()->name(),
            type: $topMatch->partner()->type(),
            occurrenceCount: $topMatch->partner()->occurrenceCount() + 1,
            lastMatchedTs: new \DateTime(), // Current timestamp
        );

        $this->partnerRepository->update($updatedPartner);

        return $topMatch;
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Calculate all 6 factors for a single candidate partner.
     * 
     * Factors:
     * 1. substring: +100 if search text contains partner name
     * 2. keyword: +10 per keyword match
     * 3. account: +80 if account number matches
     * 4. occurrence: multiplier (1.0 / sqrt(count), minimum 0.5)
     * 5. recency: multiplier (exponential decay over days)
     * 6. clustering: multiplier (bonus for accounts with few partners)
     * 
     * @param string $searchText Original search text
     * @param string[] $searchKeywords Extracted keywords from search text
     * @param PartnerEntity $candidate Partner being scored
     * @param string $accountNumber Transaction account (empty when unavailable)
     * @param string[] $candidateAccounts Accounts associated with the candidate
     * @param string $partnerType Partner type key
     * @param string|null $category Transaction category for category-based scoring
     * @return array{substring: float, keyword: float, account: float, occurrence: float, recency: float, clustering: float, category: float}
     */
    private function calculateFactors(
        string $searchText,
        array $searchKeywords,
        PartnerEntity $candidate,
        string $accountNumber,
        array $candidateAccounts,
        int $clusterSize,
        string $partnerType,
        ?string $category = null
    ): array {
        $partnerName = $candidate->name();
        $partnerKeywords = $this->keywordExtractor->extract($partnerName, 'name');

        // Handle null lastMatchedTs
        $lastMatchedTs = $candidate->lastMatchedTs() ?? new \DateTime('-1 year');

        // Get category tallies for this partner
        $categoryTallies = [];
        if ($category !== null) {
            $topCategories = $this->partnerDataRepository->getTopCategoriesByPartner(
                $candidate->id(),
                $candidate->type()->value,
                10
            );
            foreach ($topCategories as $catData) {
                $categoryTallies[$catData['category']] = $catData['total_occurrences'];
            }
        }

        return [
            'substring' => $this->scoringEngine->calculateSubstringScore($searchText, $partnerName),
            'keyword' => $this->scoringEngine->calculateKeywordScore($searchKeywords, $partnerKeywords),
            'account' => $this->scoringEngine->calculateAccountScore($accountNumber, $candidateAccounts),
            'occurrence' => $this->scoringEngine->calculateOccurrenceMultiplier($candidate->occurrenceCount()),
            'recency' => $this->scoringEngine->calculateRecencyMultiplier($lastMatchedTs, new \DateTime()),
            'clustering' => $this->scoringEngine->calculateClusteringBonus($accountNumber, $clusterSize, $partnerType),
            'category' => $this->scoringEngine->calculateCategoryScore($category ?? '', $categoryTallies),
        ];
    }

    /**
     * Group repository account associations by candidate partner identity.
     *
     * The candidate entity has no branch/detail id, so associations are keyed
     * by partner ID and type only; all branches of a partner contribute.
     *
     * @param array<int,array{partner_id:int|string,partner_type:int|string,account:string}> $associations
     *
     * @return array<string,string[]>
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function groupAccountsByPartner(array $associations): array
    {
        $grouped = [];

        foreach ($associations as $association) {
            $key = (int) $association['partner_id'] . ':' . (int) $association['partner_type'];
            $grouped[$key][] = trim((string) $association['account']);
        }

        return $grouped;
    }

    /**
     * Build the lookup key used for a candidate partner.
     *
     * @param PartnerEntity $candidate Candidate partner
     *
     * @return string
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function partnerKey(PartnerEntity $candidate): string
    {
        return $candidate->id() . ':' . $this->partnerTypeId($candidate->type());
    }

    /**
     * Map the domain partner type to the stored partner type id.
     *
     * @param PartnerType $type Partner type
     *
     * @return int Stored partner type id
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function partnerTypeId(PartnerType $type): int
    {
        return [
            PartnerType::SUPPLIER->value => 1,
            PartnerType::CUSTOMER->value => 2,
            PartnerType::QUICK_ENTRY->value => 3,
            PartnerType::BANK_TRANSFER->value => 4,
        ][$type->value];
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Calculate final confidence from all 6 factors.
     * 
     * Formula (from ScoringEngine):
     * (substring + keyword + account) × occurrence × recency × clustering
     * Clamped to [0.0, 1.0]
     * 
     * @param array $factors Six factors from calculateFactors()
     * @return float Confidence [0.0 to 1.0]
     */
    private function calculateConfidence(array $factors): float
    {
        // Use ScoringEngine to combine factors
        $totalScore = $this->scoringEngine->calculateCombinedScore($factors);

        // Normalize to [0.0, 1.0]
        // Max possible score: (100 + 100 + 80) × 1.0 × 1.0 × 1.2 = 295.2
        $maxScore = 295.2;
        $normalized = min(1.0, max(0.0, $totalScore / $maxScore));

        return $normalized;
    }
}
