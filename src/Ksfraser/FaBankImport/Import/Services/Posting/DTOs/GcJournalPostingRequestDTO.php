<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Services\Posting\DTOs;

use DateTimeImmutable;

/**
 * Immutable request object for posting a GnuCash transaction as a journal entry.
 *
 * One request per GC transaction. Contains the duplicate transaction metadata
 * and all split rows that make up the journal entry lines.
 *
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
final class GcJournalPostingRequestDTO
{
    public readonly int $duplicateId;
    public readonly string $transactionCode;
    public readonly float $amount;
    public readonly string $decisionStatus;
    public readonly string $decidedBy;
    public readonly DateTimeImmutable $decidedAt;
    public readonly string $decisionReason;
    /** @var GcSplitRow[] */
    public readonly array $splits;
    /** @var bool Whether GST should be posted to a separate GL line (UI-set) */
    public readonly bool $gstFlag;

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function __construct(
        int $duplicateId,
        string $transactionCode,
        float $amount,
        string $decisionStatus,
        string $decidedBy,
        DateTimeImmutable $decidedAt,
        array $splits,
        bool $gstFlag = false,
        string $decisionReason = ''
    ) {
        $this->duplicateId = $duplicateId;
        $this->transactionCode = $transactionCode;
        $this->amount = $amount;
        $this->decisionStatus = $decisionStatus;
        $this->decidedBy = $decidedBy;
        $this->decidedAt = $decidedAt;
        $this->splits = $splits;
        $this->gstFlag = $gstFlag;
        $this->decisionReason = $decisionReason;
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
            'amount' => $this->amount,
            'decision_status' => $this->decisionStatus,
            'decided_by' => $this->decidedBy,
            'decided_at' => $this->decidedAt->format(\DateTime::ATOM),
            'decision_reason' => $this->decisionReason,
            'gst_flag' => $this->gstFlag,
            'split_count' => count($this->splits),
            'splits' => array_map(
                fn(GcSplitRow $s): array => $s->toArray(),
                $this->splits
            ),
        ];
    }
}
