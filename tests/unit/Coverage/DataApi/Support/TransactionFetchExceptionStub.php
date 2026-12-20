<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Exceptions;

/**
 * Test-only stand-in for the missing `TransactionFetchException`.
 *
 * `ProcessStatementsFetchService` imports and throws
 * `Ksfraser\FaBankImport\Import\Exceptions\TransactionFetchException`, but no
 * such class exists anywhere in the repository. Without it, every error path in
 * that service fatals with "Class not found". This stub lets the coverage suite
 * exercise those paths while the production class is still missing.
 *
 * @internal test-only
 */
if (!class_exists(__NAMESPACE__ . '\\TransactionFetchException')) {
    class TransactionFetchException extends \RuntimeException
    {
        /**
         * @param string $sql
         * @param string $message
         * @return static
         */
        public static function queryFailed(string $sql, string $message): self
        {
            return new self('Query failed [' . $sql . ']: ' . $message);
        }

        /**
         * @param int $statementId
         * @return static
         */
        public static function notFound(int $statementId): self
        {
            return new self('Statement not found: ' . $statementId);
        }
    }
}
