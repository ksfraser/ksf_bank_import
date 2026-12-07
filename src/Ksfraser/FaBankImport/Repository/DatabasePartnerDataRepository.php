<?php

namespace Ksfraser\FaBankImport\Repository;

use Ksfraser\FaBankImport\Domain\ValueObjects\PartnerData;
use Ksfraser\FaBankImport\Domain\Exceptions\PartnerDataNotFoundException;
use ksfraser\CommonDb\Contract\DbConnectionInterface;
use RuntimeException;

/**
 * Database implementation of PartnerDataRepository
 *
 * FrontAccounting has no prepared statements, so the "?" placeholders are
 * resolved to escaped literals by the ParameterBinder (which delegates the
 * quoting to the FaDbAdapter of ksfraser/ksf-common-db) before the statement
 * is handed to FA's db_query().
 *
 * @package Ksfraser\FaBankImport\Repository
 * @author  Kevin Fraser
 * @version 1.0.0
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 */
class DatabasePartnerDataRepository implements PartnerDataRepositoryInterface
{
    /**
     * @var string Table name (with TB_PREF)
     */
    private string $tableName;

    /**
     * @var ParameterBinder Resolves the "?" placeholders to escaped literals
     */
    private $binder;

    /**
     * Constructor
     *
     * @param DbConnectionInterface|null $db Optional connection used for quoting
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function __construct(?DbConnectionInterface $db = null)
    {
        if (!defined('TB_PREF')) {
            throw new RuntimeException('TB_PREF constant not defined');
        }
        $this->tableName = TB_PREF . 'bi_partners_data';
        $this->binder = new ParameterBinder($db);
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function find(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $data
    ): ?PartnerData {
        // category is now part of the unique key; find without category
        // returns the first matching row regardless of category
        $sql = "SELECT * FROM `{$this->tableName}` 
                WHERE partner_id = ? 
                AND partner_type = ? 
                AND partner_detail_id = ? 
                AND data = ?
                LIMIT 1";

        $result = db_query($this->binder->bind($sql, [$partnerId, $partnerType, $partnerDetailId, $data]));

        if ($row = db_fetch($result)) {
            return PartnerData::fromArray($row);
        }

        return null;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     */
    public function findByPartnerAndCategory(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $category
    ): array {
        $sql = "SELECT * FROM `{$this->tableName}` 
                WHERE partner_id = ? 
                AND partner_type = ? 
                AND partner_detail_id = ? 
                AND category <=> ?
                ORDER BY occurrence_count DESC, data ASC";

        $result = db_query($this->binder->bind($sql, [$partnerId, $partnerType, $partnerDetailId, $category]));

        $partnerDataList = [];
        while ($row = db_fetch($result)) {
            $partnerDataList[] = PartnerData::fromArray($row);
        }

        return $partnerDataList;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function findByPartner(int $partnerId, ?int $partnerType = null): array
    {
        $sql = "SELECT * FROM `{$this->tableName}` 
                WHERE partner_id = ?";
        $params = [$partnerId];

        if ($partnerType !== null) {
            $sql .= " AND partner_type = ?";
            $params[] = $partnerType;
        }

        $sql .= " ORDER BY occurrence_count DESC, data ASC";

        $result = db_query($this->binder->bind($sql, $params));

        $partnerDataList = [];
        while ($row = db_fetch($result)) {
            $partnerDataList[] = PartnerData::fromArray($row);
        }

        return $partnerDataList;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function findByKeyword(string $keyword, ?int $partnerType = null): array
    {
        $sql = "SELECT * FROM `{$this->tableName}` 
                WHERE data LIKE ?";
        $params = ['%' . $this->escapeLike($keyword) . '%'];

        if ($partnerType !== null) {
            $sql .= " AND partner_type = ?";
            $params[] = $partnerType;
        }

        $sql .= " ORDER BY occurrence_count DESC, data ASC";

        $result = db_query($this->binder->bind($sql, $params));

        $partnerDataList = [];
        while ($row = db_fetch($result)) {
            $partnerDataList[] = PartnerData::fromArray($row);
        }

        return $partnerDataList;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function searchByKeywords(
        array $keywords,
        ?int $partnerType = null,
        int $limit = 10
    ): array {
        if (empty($keywords)) {
            return [];
        }

        // Build LIKE conditions for each keyword
        $likeClauses = [];
        $params = [];
        foreach ($keywords as $keyword) {
            $likeClauses[] = "data LIKE ?";
            $params[] = '%' . $this->escapeLike($keyword) . '%';
        }

        $sql = "SELECT 
                    partner_id,
                    partner_type,
                    partner_detail_id,
                    data,
                    category,
                    occurrence_count
                FROM `{$this->tableName}` 
                WHERE (" . implode(' OR ', $likeClauses) . ")";

        if ($partnerType !== null) {
            $sql .= " AND partner_type = ?";
            $params[] = $partnerType;
        }

        $result = db_query($this->binder->bind($sql, $params));

        // Group results by partner and calculate scores
        $partnerMatches = [];
        while ($row = db_fetch($result)) {
            $partnerKey = sprintf(
                '%d_%d_%d',
                $row['partner_id'],
                $row['partner_type'],
                $row['partner_detail_id']
            );

            if (!isset($partnerMatches[$partnerKey])) {
                $partnerMatches[$partnerKey] = [
                    'partner_id' => (int)$row['partner_id'],
                    'partner_type' => (int)$row['partner_type'],
                    'partner_detail_id' => (int)$row['partner_detail_id'],
                    'matched_keywords' => [],
                    'categories' => [],
                    'total_score' => 0,
                ];
            }

            // Check which keywords matched this data
            foreach ($keywords as $keyword) {
                if (stripos($row['data'], $keyword) !== false) {
                    if (!in_array($keyword, $partnerMatches[$partnerKey]['matched_keywords'])) {
                        $partnerMatches[$partnerKey]['matched_keywords'][] = $keyword;
                    }
                    $partnerMatches[$partnerKey]['total_score'] += (int)$row['occurrence_count'];
                }
            }

            // Track category tallies for this partner
            $category = $row['category'] ?? null;
            if ($category !== null) {
                if (!isset($partnerMatches[$partnerKey]['categories'][$category])) {
                    $partnerMatches[$partnerKey]['categories'][$category] = 0;
                }
                $partnerMatches[$partnerKey]['categories'][$category] += (int)$row['occurrence_count'];
            }
        }

        // Sort by number of matched keywords (desc), then by score (desc)
        usort($partnerMatches, function($a, $b) {
            $keywordCountCompare = count($b['matched_keywords']) - count($a['matched_keywords']);
            if ($keywordCountCompare !== 0) {
                return $keywordCountCompare;
            }
            return $b['total_score'] - $a['total_score'];
        });

        // Apply limit
        $results = array_slice($partnerMatches, 0, $limit);

        // Add top categories to each result
        foreach ($results as &$match) {
            arsort($match['categories']);
            $match['top_categories'] = array_keys(array_slice($match['categories'], 0, 3));
            unset($match['categories']);
        }
        unset($match);

        return $results;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function save(PartnerData $partnerData): bool
    {
        // Use INSERT ... ON DUPLICATE KEY UPDATE for upsert
        // category is part of the unique key, so same keyword+category = same row
        $sql = "INSERT INTO `{$this->tableName}` 
                (partner_id, partner_type, partner_detail_id, data, category, occurrence_count)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE occurrence_count = occurrence_count + VALUES(occurrence_count)";

        $result = db_query($this->binder->bind($sql, [
            $partnerData->getPartnerId(),
            $partnerData->getPartnerType(),
            $partnerData->getPartnerDetailId(),
            $partnerData->getData(),
            $partnerData->getCategory(),
            $partnerData->getOccurrenceCount(),
        ]));

        return $result !== false;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function delete(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $data
    ): bool {
        // category is part of the unique key; use NULL-safe comparison
        $sql = "DELETE FROM `{$this->tableName}` 
                WHERE partner_id = ? 
                AND partner_type = ? 
                AND partner_detail_id = ? 
                AND data = ?
                AND category <=> ?
                LIMIT 1";

        $result = db_query($this->binder->bind($sql, [$partnerId, $partnerType, $partnerDetailId, $data, null]));

        return $result !== false;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function deleteByPartner(int $partnerId, ?int $partnerType = null): int
    {
        $sql = "DELETE FROM `{$this->tableName}` 
                WHERE partner_id = ?";
        $params = [$partnerId];

        if ($partnerType !== null) {
            $sql .= " AND partner_type = ?";
            $params[] = $partnerType;
        }

        $result = db_query($this->binder->bind($sql, $params));

        // Since we don't have db_num_affected_rows, return 1 for success, 0 for failure
        return $result !== false ? 1 : 0;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function incrementOccurrence(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $keyword,
        int $increment = 1
    ): bool {
        // Use INSERT ... ON DUPLICATE KEY UPDATE
        // category is NULL for keyword-only matches (no category assigned yet)
        $sql = "INSERT INTO `{$this->tableName}` 
                (partner_id, partner_type, partner_detail_id, data, category, occurrence_count)
                VALUES (?, ?, ?, ?, NULL, ?)
                ON DUPLICATE KEY UPDATE occurrence_count = occurrence_count + ?";

        $result = db_query($this->binder->bind($sql, [
            $partnerId,
            $partnerType,
            $partnerDetailId,
            $keyword,
            $increment,
            $increment
        ]));

        return $result !== false;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     */
    public function incrementCategoryOccurrence(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $keyword,
        string $category,
        int $increment = 1
    ): bool {
        // Use INSERT ... ON DUPLICATE KEY UPDATE
        // category is part of the unique key
        $sql = "INSERT INTO `{$this->tableName}` 
                (partner_id, partner_type, partner_detail_id, data, category, occurrence_count)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE occurrence_count = occurrence_count + ?";

        $result = db_query($this->binder->bind($sql, [
            $partnerId,
            $partnerType,
            $partnerDetailId,
            $keyword,
            $category,
            $increment,
            $increment
        ]));

        return $result !== false;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function count(?int $partnerType = null): int
    {
        $sql = "SELECT COUNT(*) as total FROM `{$this->tableName}`";
        $params = [];

        if ($partnerType !== null) {
            $sql .= " WHERE partner_type = ?";
            $params[] = $partnerType;
        }

        $result = db_query($this->binder->bind($sql, $params));
        $row = db_fetch($result);

        return (int)$row['total'];
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function exists(
        int $partnerId,
        int $partnerType,
        int $partnerDetailId,
        string $data
    ): bool {
        return $this->find($partnerId, $partnerType, $partnerDetailId, $data) !== null;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function getTopKeywords(int $limit = 20, ?int $partnerType = null): array
    {
        $sql = "SELECT data, SUM(occurrence_count) as total_occurrences
                FROM `{$this->tableName}`";
        $params = [];

        if ($partnerType !== null) {
            $sql .= " WHERE partner_type = ?";
            $params[] = $partnerType;
        }

        $sql .= " GROUP BY data
                  ORDER BY total_occurrences DESC
                  LIMIT ?";
        $params[] = $limit;

        $result = db_query($this->binder->bind($sql, $params));

        $keywords = [];
        while ($row = db_fetch($result)) {
            $keywords[] = [
                'data' => $row['data'],
                'total_occurrences' => (int)$row['total_occurrences'],
            ];
        }

        return $keywords;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     */
    public function getTopCategoriesByPartner(
        int $partnerId,
        int $partnerType,
        int $limit = 10
    ): array {
        $sql = "SELECT category, SUM(occurrence_count) as total_occurrences
                FROM `{$this->tableName}`
                WHERE partner_id = ? 
                AND partner_type = ?
                AND category IS NOT NULL
                GROUP BY category
                ORDER BY total_occurrences DESC
                LIMIT ?";

        $result = db_query($this->binder->bind($sql, [$partnerId, $partnerType, $limit]));

        $categories = [];
        while ($row = db_fetch($result)) {
            $categories[] = [
                'category' => $row['category'],
                'total_occurrences' => (int)$row['total_occurrences'],
            ];
        }

        return $categories;
    }

    /**
     * Escape special characters in LIKE patterns
     *
     * Escapes %, _ and \ characters that have special meaning in LIKE clauses.
     *
     * @param string $value Value to escape
     *
     * @return string Escaped value
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function escapeLike(string $value): string
    {
        return str_replace(
            ['\\', '%', '_'],
            ['\\\\', '\\%', '\\_'],
            $value
        );
    }
}
