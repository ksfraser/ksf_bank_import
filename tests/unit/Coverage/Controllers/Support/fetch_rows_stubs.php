<?php

declare(strict_types=1);

/**
 * Namespaced db_fetch_assoc() doubles for the two BankImportController copies.
 *
 * @package Ksfraser\FaBankImport\Tests\Coverage\Controllers\Support
 */

namespace Ksfraser\FaBankImport\Controller {

    if (!class_exists(__NAMESPACE__ . '\\FetchRowsState', false)) {
        final class FetchRowsState
        {
            /** @var array<int, array<string, mixed>> */
            public static array $rows = array();

            public static int $index = 0;

            public static function reset(array $rows): void
            {
                self::$rows = $rows;
                self::$index = 0;
            }
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\db_fetch_assoc')) {
        function db_fetch_assoc($result)
        {
            return FetchRowsState::$rows[FetchRowsState::$index++] ?? false;
        }
    }
}

namespace Ksfraser\FaBankImport\Controllers {

    if (!class_exists(__NAMESPACE__ . '\\FetchRowsState', false)) {
        final class FetchRowsState
        {
            /** @var array<int, array<string, mixed>> */
            public static array $rows = array();

            public static int $index = 0;

            public static function reset(array $rows): void
            {
                self::$rows = $rows;
                self::$index = 0;
            }
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\db_fetch_assoc')) {
        function db_fetch_assoc($result)
        {
            return FetchRowsState::$rows[FetchRowsState::$index++] ?? false;
        }
    }
}
