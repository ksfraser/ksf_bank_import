<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Exceptions;

/**
 * Thrown when a transaction amount is invalid (zero, negative, or above the
 * configured maximum).
 *
 * Stable code 1002.
 *
 * @extends TransactionValidationException
 * @BABOK FR-PROC-003 | BR-PROC-001 | UAT-PROC-001
 * @since 1.0.0
 */
class InvalidAmountException extends TransactionValidationException
{
    /**
     * @BABOK FR-PROC-003 | BR-PROC-001 | UAT-PROC-001
     */
    public function __construct(string $message = 'Invalid transaction amount')
    {
        parent::__construct([$message], '', 1002);
    }
}
