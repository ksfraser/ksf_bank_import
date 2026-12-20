<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Services\Posting\DTOs;

/**
 * Result object for GC journal posting.
 *
 * Contains the posted JE lines (ready for FA gl_trans insertion) and any
 * unmapped splits that require manual resolution before posting can complete.
 *
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
final class GcJournalPostingResultDTO
{
    public const STATUS_SUCCESS = 'SUCCESS';
    public const STATUS_UNMAPPED = 'UNMAPPED';
    public const STATUS_ERROR = 'ERROR';

    public readonly int $duplicateId;
    public readonly string $transactionCode;
    public readonly string $status;
    /** @var array<int,array<string,mixed>> JE lines: account, amount, dc, memo */
    public readonly array $jeLines;
    /** @var int[] Split IDs that lack an FA GL account mapping */
    public readonly array $unmappedSplitIds;
    public readonly ?int $mainTransactionId;
    public readonly ?string $errorMessage;
    public readonly int $jeLineCount;

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function __construct(
        int $duplicateId,
        string $transactionCode,
        string $status,
        array $jeLines = [],
        array $unmappedSplitIds = [],
        ?int $mainTransactionId = null,
        ?string $errorMessage = null
    ) {
        $this->duplicateId = $duplicateId;
        $this->transactionCode = $transactionCode;
        $this->status = $status;
        $this->jeLines = $jeLines;
        $this->unmappedSplitIds = $unmappedSplitIds;
        $this->mainTransactionId = $mainTransactionId;
        $this->errorMessage = $errorMessage;
        $this->jeLineCount = count($jeLines);
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public static function success(
        int $duplicateId,
        string $transactionCode,
        array $jeLines,
        ?int $mainTransactionId = null
    ): self {
        return new self(
            $duplicateId,
            $transactionCode,
            self::STATUS_SUCCESS,
            $jeLines,
            [],
            $mainTransactionId
        );
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public static function unmapped(
        int $duplicateId,
        string $transactionCode,
        array $unmappedSplitIds,
        array $jeLines = []
    ): self {
        return new self(
            $duplicateId,
            $transactionCode,
            self::STATUS_UNMAPPED,
            $jeLines,
            $unmappedSplitIds
        );
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public static function error(
        int $duplicateId,
        string $transactionCode,
        string $errorMessage
    ): self {
        return new self(
            $duplicateId,
            $transactionCode,
            self::STATUS_ERROR,
            [],
            [],
            null,
            $errorMessage
        );
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function isSuccessful(): bool
    {
        return $this->status === self::STATUS_SUCCESS;
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function hasUnmapped(): bool
    {
        return $this->status === self::STATUS_UNMAPPED;
    }

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function isFailed(): bool
    {
        return $this->status === self::STATUS_ERROR;
    }

    /**
     * Serialize to array for logging or transmission.
     *
     * @return array<string,mixed>
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function toArray(): array
    {
        return [
            'duplicate_id' => $this->duplicateId,
            'transaction_code' => $this->transactionCode,
            'status' => $this->status,
            'je_lines' => $this->jeLines,
            'je_line_count' => $this->jeLineCount,
            'unmapped_split_ids' => $this->unmappedSplitIds,
            'main_transaction_id' => $this->mainTransactionId,
            'error_message' => $this->errorMessage,
        ];
    }
}
