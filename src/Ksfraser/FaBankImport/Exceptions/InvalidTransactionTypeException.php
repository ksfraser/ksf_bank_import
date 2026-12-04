<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Exceptions;

/**
 * Thrown when a transaction type is not one of the allowed types (C/D/B).
 *
 * Stable code 1001 so callers can distinguish this failure from other
 * validation failures without parsing the message.
 *
 * @extends TransactionValidationException
 * @BABOK FR-PROC-003 | BR-PROC-001 | UAT-PROC-001
 * @since 1.0.0
 */
class InvalidTransactionTypeException extends TransactionValidationException
{
    /**
     * @BABOK FR-PROC-003 | BR-PROC-001 | UAT-PROC-001
     */
    public function __construct(string $message = 'Invalid transaction type')
    {
        parent::__construct([$message], '', 1001);
    }
}
