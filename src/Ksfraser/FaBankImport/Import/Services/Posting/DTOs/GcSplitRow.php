<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Services\Posting\DTOs;

/**
 * Single GnuCash split row from bi_gc_splits staging table.
 *
 * One row per split within a GC transaction. Used by the GC journal posting
 * service to build JE lines (one per split) mapped to FA GL accounts.
 *
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
final class GcSplitRow
{
    public readonly int $gcSplitId;
    public readonly string $transactionCode;
    public readonly int $lineNo;
    public readonly int $totalLines;
    public readonly ?string $gcAccountCode;
    public readonly ?string $gcAccountName;
    public readonly float $splitAmount;
    public readonly string $splitDc; // 'D' or 'C'
    public readonly ?string $splitMemo;
    public readonly int $isBankSplit; // 0 or 1
    public readonly ?string $faGlAccount; // null when unmapped

    /**
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function __construct(
        int $gcSplitId,
        string $transactionCode,
        int $lineNo,
        int $totalLines,
        ?string $gcAccountCode,
        ?string $gcAccountName,
        float $splitAmount,
        string $splitDc,
        ?string $splitMemo,
        int $isBankSplit,
        ?string $faGlAccount = null
    ) {
        $this->gcSplitId = $gcSplitId;
        $this->transactionCode = $transactionCode;
        $this->lineNo = $lineNo;
        $this->totalLines = $totalLines;
        $this->gcAccountCode = $gcAccountCode;
        $this->gcAccountName = $gcAccountName;
        $this->splitAmount = $splitAmount;
        $this->splitDc = $splitDc;
        $this->splitMemo = $splitMemo;
        $this->isBankSplit = $isBankSplit;
        $this->faGlAccount = $faGlAccount;
    }

    /**
     * Create from database row array.
     *
     * @param array<string,mixed> $row
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public static function fromArray(array $row): self
    {
        return new self(
            (int) $row['gc_split_id'],
            strval($row['transaction_code']),
            (int) $row['line_no'],
            (int) $row['total_lines'],
            $row['gc_account_code'] !== null ? strval($row['gc_account_code']) : null,
            $row['gc_account_name'] !== null ? strval($row['gc_account_name']) : null,
            (float) $row['split_amount'],
            strval($row['split_dc']),
            $row['split_memo'] !== null ? strval($row['split_memo']) : null,
            (int) $row['is_bank_split'],
            $row['fa_gl_account'] !== null ? strval($row['fa_gl_account']) : null
        );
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
            'gc_split_id' => $this->gcSplitId,
            'transaction_code' => $this->transactionCode,
            'line_no' => $this->lineNo,
            'total_lines' => $this->totalLines,
            'gc_account_code' => $this->gcAccountCode,
            'gc_account_name' => $this->gcAccountName,
            'split_amount' => $this->splitAmount,
            'split_dc' => $this->splitDc,
            'split_memo' => $this->splitMemo,
            'is_bank_split' => $this->isBankSplit,
            'fa_gl_account' => $this->faGlAccount,
        ];
    }

    /**
     * Whether this split has an FA GL account mapping resolved.
     *
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function isMapped(): bool
    {
        return $this->faGlAccount !== null && $this->faGlAccount !== '';
    }
}
