<?php

/**

 */

namespace Ksfraser\FaBankImport\Services;

use Ksfraser\FaBankImport\Domain\ValueObjects\PartnerData;
use Ksfraser\FaBankImport\Domain\Exceptions\PartnerDataNotFoundException;
use Ksfraser\FaBankImport\Repository\PartnerDataRepositoryInterface;
use Ksfraser\FaBankImport\Repository\PartnerTransactionProviderInterface;
use Ksfraser\FaBankImport\Repository\DatabasePartnerTransactionProvider;
use InvalidArgumentException;

/**
 * @BABOK FR-PROC-002 | FR-PROC-014 | BR-PROC-001 | UAT-PROC-001

 * Service for partner data CRUD operations
 *
 * Provides business logic layer for managing partner keyword data,
 * including validation, deduplication, and batch operations.
 *
 * @package Ksfraser\FaBankImport\Services
 * @author  Kevin Fraser
 * @version 1.0.0
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 */
class PartnerDataService
{
    /**
     * @var PartnerDataRepositoryInterface Repository for partner data
     */
    private PartnerDataRepositoryInterface $repository;

    /**
     * @var KeywordExtractorService Keyword extraction service
     */
    private KeywordExtractorService $extractor;

    /**
     * @var PartnerTransactionProviderInterface|null Transaction source
     */
    private $transactionProvider;

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Constructor
     *
     * @param PartnerDataRepositoryInterface       $repository          Partner data repository
     * @param KeywordExtractorService              $extractor           Keyword extraction service
     * @param PartnerTransactionProviderInterface|null $transactionProvider Optional transaction source
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function __construct(
        PartnerDataRepositoryInterface $repository,
        KeywordExtractorService $extractor,
        ?PartnerTransactionProviderInterface $transactionProvider = null
    ) {
        $this->repository = $repository;
        $this->extractor = $extractor;
        $this->transactionProvider = $transactionProvider;
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Save partner data entry
     *
     * Creates or updates a partner data entry. If the entry already exists,
     * updates the occurrence count.
     *
     * @param PartnerData $partnerData Partner data to save
     *
     * @return bool True on success
     * @throws \RuntimeException If save fails
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function save(PartnerData $partnerData): bool
    {
        return $this->repository->save($partnerData);
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Save a keyword for a partner
     *
     * Convenience method that creates a PartnerData value object and saves it.
     *
     * @param int    $partnerId       Partner ID
     * @param int    $partnerType     Partner type constant
     * @param int    $partnerDetailId Detail ID
     * @param string $keyword         Keyword to save
     * @param int    $occurrenceCount Initial occurrence count (default 1)
     *
     * @return bool True on success
     * @throws InvalidArgumentException If keyword is invalid
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function saveKeyword(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $keyword,
        int $occurrenceCount = 1
    ): bool {
        // Validate keyword
        if (!$this->extractor->isValid($keyword)) {
            throw new InvalidArgumentException("Invalid keyword: {$keyword}");
        }

        $partnerData = new PartnerData(
            $partnerId,
            $partnerType,
            $partnerDetailId,
            $keyword,
            $occurrenceCount
        );

        return $this->repository->save($partnerData);
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Extract and save keywords from text for a partner
     *
     * Extracts all valid keywords from text and saves them for the partner.
     * Updates occurrence count if keyword already exists.
     *
     * @param int    $partnerId       Partner ID
     * @param int    $partnerType     Partner type constant
     * @param int    $partnerDetailId Detail ID
     * @param string $text            Text to extract keywords from
     *
     * @return int Number of keywords saved
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function saveKeywordsFromText(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $text
    ): int {
        $keywords = $this->extractor->extractAsStrings($text);
        
        $savedCount = 0;
        foreach ($keywords as $keyword) {
            try {
                if ($this->saveKeyword($partnerId, $partnerType, $partnerDetailId, $keyword)) {
                    $savedCount++;
                }
            } catch (InvalidArgumentException $e) {
                // Skip invalid keywords
                continue;
            }
        }

        return $savedCount;
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Increment occurrence count for a keyword
     *
     * Atomically increments the occurrence count. If the keyword doesn't exist,
     * creates it with the increment value as initial count.
     *
     * @param int    $partnerId       Partner ID
     * @param int    $partnerType     Partner type constant
     * @param int    $partnerDetailId Detail ID
     * @param string $keyword         Keyword to increment
     * @param int    $increment       Amount to increment by (default 1)
     *
     * @return bool True on success
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function incrementKeywordOccurrence(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $keyword,
        int $increment = 1
    ): bool {
        return $this->repository->incrementOccurrence(
            $partnerId,
            $partnerType,
            $partnerDetailId,
            $keyword,
            $increment
        );
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Find partner data by unique key
     *
     * @param int    $partnerId       Partner ID
     * @param int    $partnerType     Partner type constant
     * @param int    $partnerDetailId Detail ID
     * @param string $keyword         Keyword data
     *
     * @return PartnerData|null Partner data or null if not found
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function find(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $keyword
    ): ?PartnerData {
        return $this->repository->find($partnerId, $partnerType, $partnerDetailId, $keyword);
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Get all keywords for a partner
     *
     * @param int      $partnerId   Partner ID
     * @param int|null $partnerType Optional partner type filter
     *
     * @return array<PartnerData> Array of PartnerData objects
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function getPartnerKeywords(int $partnerId, ?int $partnerType = null): array
    {
        return $this->repository->findByPartner($partnerId, $partnerType);
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Delete partner data entry
     *
     * @param int    $partnerId       Partner ID
     * @param int    $partnerType     Partner type constant
     * @param int    $partnerDetailId Detail ID
     * @param string $keyword         Keyword to delete
     *
     * @return bool True on success
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function delete(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $keyword
    ): bool {
        return $this->repository->delete($partnerId, $partnerType, $partnerDetailId, $keyword);
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Delete all keywords for a partner
     *
     * @param int      $partnerId   Partner ID
     * @param int|null $partnerType Optional partner type filter
     *
     * @return int Number of entries deleted
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function deletePartnerKeywords(int $partnerId, ?int $partnerType = null): int
    {
        return $this->repository->deleteByPartner($partnerId, $partnerType);
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Check if a keyword exists for a partner
     *
     * @param int    $partnerId       Partner ID
     * @param int    $partnerType     Partner type constant
     * @param int    $partnerDetailId Detail ID
     * @param string $keyword         Keyword to check
     *
     * @return bool True if exists
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function exists(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $keyword
    ): bool {
        return $this->repository->exists($partnerId, $partnerType, $partnerDetailId, $keyword);
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Get total count of partner data entries
     *
     * @param int|null $partnerType Optional partner type filter
     *
     * @return int Total number of entries
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function count(?int $partnerType = null): int
    {
        return $this->repository->count($partnerType);
    }

    /**
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Get top keywords across all partners
     *
     * Returns the most frequently occurring keywords.
     *
     * @param int      $limit       Number of top keywords to return
     * @param int|null $partnerType Optional partner type filter
     *
     * @return array<array> Array of keyword data with 'data' and 'total_occurrences'
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function getTopKeywords(int $limit = 20, ?int $partnerType = null): array
    {
        return $this->repository->getTopKeywords($limit, $partnerType);
    }

    /**
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     * Rebuild keywords for a partner from current transaction data
     *
     * Removes the partner's existing keywords, reads their settled transactions,
     * extracts keywords from each transaction, and persists occurrence counts.
     *
     * @param int      $partnerId   Partner ID
     * @param int|null $partnerType Optional partner type filter
     *
     * @return int Number of keyword occurrences rebuilt
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function rebuildPartnerKeywords(int $partnerId, ?int $partnerType = null): int
    {
        $provider = $this->transactionProvider ?? new DatabasePartnerTransactionProvider();
        $transactions = $provider->findPartnerTransactions($partnerId, $partnerType);

        $this->repository->deleteByPartner($partnerId, $partnerType);

        $rebuiltCount = 0;
        foreach ($transactions as $transaction) {
            $keywords = $this->extractor->extractAsStrings($transaction['text']);
            foreach ($keywords as $keyword) {
                if ($this->incrementKeywordOccurrence(
                    (int) $transaction['partner_id'],
                    (int) $transaction['partner_type'],
                    (int) $transaction['partner_detail_id'],
                    $keyword
                )) {
                    $rebuiltCount++;
                }
            }
        }

        return $rebuiltCount;
    }

    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Assign a category to a partner keyword
     *
     * Records that the user assigned this category to this partner keyword.
     * Increments the category occurrence tally so that future matching can
     * suggest the most frequent category for a partner.
     *
     * If the keyword doesn't exist yet, it is created with count = 1.
     *
     * @param int    $partnerId   Partner ID
     * @param int    $partnerType Partner type constant
     * @param int    $partnerDetailId Detail ID
     * @param string $keyword     Keyword to assign category to
     * @param string $category    Category name to assign
     * @param int    $increment   Amount to increment by (default 1)
     *
     * @return bool True on success
     * @throws InvalidArgumentException If category is invalid
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     */
    public function assignCategoryToKeyword(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $keyword,
        string $category,
        int $increment = 1
    ): bool {
        if (trim($category) === '') {
            throw new InvalidArgumentException("Category cannot be empty");
        }

        return $this->repository->incrementCategoryOccurrence(
            $partnerId,
            $partnerType,
            $partnerDetailId,
            $keyword,
            $category,
            $increment
        );
    }

    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Get top categories for a partner
     *
     * Returns the most frequently assigned categories for a partner,
     * ordered by occurrence count descending. Useful for suggesting
     * the most likely category when matching a transaction to a partner.
     *
     * @param int $partnerId   Partner ID
     * @param int $partnerType Partner type constant
     * @param int $limit       Maximum number of categories to return
     *
     * @return array<array> Array of category data with 'category' and 'total_occurrences'
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     */
    public function getTopCategoriesByPartner(
        int $partnerId,
        int $partnerType,
        int $limit = 10
    ): array {
        return $this->repository->getTopCategoriesByPartner($partnerId, $partnerType, $limit);
    }
}
