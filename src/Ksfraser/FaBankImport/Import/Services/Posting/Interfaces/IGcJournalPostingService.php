<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Services\Posting\Interfaces;

use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcJournalPostingRequestDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcJournalPostingResultDTO;

/**
 * Interface for GC journal posting service.
 *
 * Posts approved GnuCash import transactions as journal entries (1 JE per GC
 * transaction), routing each split to its mapped FA GL account. GST handling:
 * when the GST flag is not set, GST amounts roll into the expense item line.
 *
 * Splits without an FA GL account mapping are reported as unmapped and block
 * posting until a mapping is provided.
 *
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
interface IGcJournalPostingService
{
    /**
     * Post a single GC transaction as a journal entry.
     *
     * Resolves FA GL accounts for all splits via the mapping table, applies
     * GST rolling when the GST flag is not set, and builds JE line data ready
     * for FA gl_trans insertion.
     *
     * @param GcJournalPostingRequestDTO $request
     * @return GcJournalPostingResultDTO
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function postGcJournal(GcJournalPostingRequestDTO $request): GcJournalPostingResultDTO;

    /**
     * Post multiple GC transactions as journal entries.
     *
     * @param GcJournalPostingRequestDTO[] $requests
     * @return GcJournalPostingResultDTO[]
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public function postBatch(array $requests): array;
}
