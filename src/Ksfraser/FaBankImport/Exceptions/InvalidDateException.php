<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Exceptions;

/**
 * Thrown when a transaction date is missing or not in Y-m-d format.
 *
 * Stable code 1003.
 *
 * @extends TransactionValidationException
 * @BABOK FR-PROC-003 | BR-PROC-001 | UAT-PROC-001
 * @since 1.0.0
 */
class InvalidDateException extends TransactionValidationException
{
    /**
     * @BABOK FR-PROC-003 | BR-PROC-001 | UAT-PROC-001
     */
    public function __construct(string $message = 'Invalid transaction date')
    {
        parent::__construct([$message], '', 1003);
    }
}
