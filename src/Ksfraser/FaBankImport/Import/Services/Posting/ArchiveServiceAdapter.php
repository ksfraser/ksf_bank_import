<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Services\Posting;

use InvalidArgumentException;
use Ksfraser\FaBankImport\Import\Services\Archive\ArchiveService;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IArchiveService;

/**
 * Adapts the existing ArchiveService API to the posting workflow's
 * IArchiveService contract.
 *
 * The adapter maps REJECTED to archiveRejected() and INVESTIGATE to
 * archiveForInvestigation(), preserving the existing validation and audit
 * behaviour in ArchiveService.
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class ArchiveServiceAdapter implements IArchiveService
{
    public const DEFAULT_ARCHIVED_BY = 'system';

    /** @var ArchiveService */
    private $archiveService;

    /** @var string */
    private $archivedBy;

    /**
     * @param ArchiveService $archiveService
     * @param string $archivedBy Actor recorded on the archive entry
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function __construct(ArchiveService $archiveService, string $archivedBy = self::DEFAULT_ARCHIVED_BY)
    {
        $this->archiveService = $archiveService;
        $this->archivedBy = $archivedBy;
    }

    /**
     * @param int $duplicateId
     * @param string $reason REJECTED or INVESTIGATE
     * @param string $notes Optional detailed reason/notes
     * @return bool True when archived
     * @throws InvalidArgumentException For an unsupported reason
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function archive(int $duplicateId, string $reason, string $notes = ''): bool
    {
        $normalizedReason = strtoupper(trim($reason));

        if ($normalizedReason === 'REJECTED') {
            $this->archiveService->archiveRejected($duplicateId, $notes, $this->archivedBy);
            return true;
        }

        if ($normalizedReason === 'INVESTIGATE') {
            $this->archiveService->archiveForInvestigation($duplicateId, $notes, $this->archivedBy);
            return true;
        }

        throw new InvalidArgumentException("Unsupported archive reason: {$reason}");
    }
}
