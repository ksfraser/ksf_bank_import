<?php

declare(strict_types=1);

/**
 * Namespaced FrontAccounting DB doubles for ProcessStatementsFetchService.
 *
 * @package Ksfraser\FaBankImport\Tests\Coverage\DataApi\Support
 */

namespace Ksfraser\FaBankImport\Import\Services {

    if (!class_exists(__NAMESPACE__ . '\\FetchDbState', false)) {
        /**
         * Mutable row queues consumed by the db_fetch_assoc() double.
         */
        final class FetchDbState
        {
            /** @var array<int, array<string, mixed>> */
            public static array $statementRows = array();

            /** @var array<int, array<string, mixed>> */
            public static array $transactionRows = array();

            /** @var array<string, int> */
            public static array $cursors = array();

            public static function reset(): void
            {
                self::$statementRows = array();
                self::$transactionRows = array();
                self::$cursors = array();
            }
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\db_query')) {
        /**
         * @param string $sql   SQL statement.
         * @param string $error Error message.
         * @return string Result-set key.
         */
        function db_query($sql, $error = ''): string
        {
            return strpos($sql, 'bi_transactions') !== false ? 'transactions' : 'statements';
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\db_fetch_assoc')) {
        /**
         * @param string $result Result-set key.
         * @return array<string, mixed>|false
         */
        function db_fetch_assoc($result)
        {
            $rows = $result === 'transactions' ? FetchDbState::$transactionRows : FetchDbState::$statementRows;
            $index = FetchDbState::$cursors[$result] ?? 0;
            FetchDbState::$cursors[$result] = $index + 1;

            return $rows[$index] ?? false;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\db_escape')) {
        /**
         * @param mixed $value Value to escape.
         * @return string
         */
        function db_escape($value): string
        {
            return "'" . (string) $value . "'";
        }
    }
}
