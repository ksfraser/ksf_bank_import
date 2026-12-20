<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Exceptions;

use RuntimeException;

/**
 * Raised when a posting operation cannot be completed.
 *
 * @package Ksfraser\FaBankImport\Import\Exceptions
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
class PostingException extends RuntimeException
{
}
