<?php

namespace Ksfraser\FaBankImport\Application\Partner;

/**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
 *
 * Value Object representing a single keyword with scoring metadata.
 *
 * Carries the source field (merchant, category, memo, etc.) and position
 * within that field so the scoring engine can apply configurable field and
 * position weights.
 *
 * @package Ksfraser\FaBankImport\Application\Partner
 * @since 2.2.0
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
 */
class Keyword
{
    /** @var string The keyword text (normalized) */
    public $word;

    /** @var string|null Source field: merchant, category, memo, account, title, null = unknown */
    public $field;

    /** @var int|null 0-based position within the source field, null = unknown */
    public $position;

    /** @var float Computed weight = field_weight × position_weight */
    public $weight;

    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     *
     * @param string $word      Keyword text.
     * @param string|null $field Source field name.
     * @param int|null $position Position within the field.
     * @param float $weight Computed weight.
     */
    public function __construct(
        $word,
        $field = null,
        $position = null,
        $weight = 1.0
    ) {
        $this->word = $word;
        $this->field = $field;
        $this->position = $position;
        $this->weight = $weight;
    }

    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Get keyword text.
     *
     * @return string
     */
    public function getWord()
    {
        return $this->word;
    }

    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Get source field.
     *
     * @return string|null
     */
    public function getField()
    {
        return $this->field;
    }

    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Get position within field.
     *
     * @return int|null
     */
    public function getPosition()
    {
        return $this->position;
    }

    /**
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     * Get computed weight.
     *
     * @return float
     */
    public function getWeight()
    {
        return (float) $this->weight;
    }
}
