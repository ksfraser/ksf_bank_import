<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Results;

/**
 * Test-only stand-in for the missing `OperationResult` parent class.
 *
 * `ValidationResult` extends `Ksfraser\FaBankImport\Import\Results\OperationResult`
 * but no such class exists anywhere in the repository, so the production class
 * cannot even be autoloaded. This stub is declared by the coverage test suite so
 * the concrete `ValidationResult` behaviour can be exercised. It is NOT
 * production code and must never be added to `src/`.
 *
 * @internal test-only
 */
if (!class_exists(__NAMESPACE__ . '\\OperationResult')) {
    class OperationResult
    {
        /** @var bool */
        public $success = false;

        /**
         * Minimal success factory mirroring the surface ValidationResult uses.
         *
         * @return static
         */
        public static function success(): self
        {
            $result = new self();
            $result->success = true;
            return $result;
        }
    }
}
