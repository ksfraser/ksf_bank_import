<?php

declare(strict_types=1);

/**
 * Entry point for clean child processes used by the coverage tests.
 *
 * Unlike tests/unit/LineItems/Support/isolated_runner.php this runner does
 * NOT load the Composer autoloader (and therefore does not load FAMock).  A
 * scenario is responsible for declaring the handful of FA functions it needs
 * and can then register a minimal PSR-4 loader or require Composer itself.
 *
 * Usage: php clean_runner.php <scenario> <coverage-file> [args...]
 */

$scenario = isset($argv[1]) ? (string) $argv[1] : '';
$coverageFile = isset($argv[2]) ? (string) $argv[2] : '';

$root = dirname(__DIR__, 4);
define('KSF_COVERAGE_ROOT', $root);

if (!function_exists('xdebug_start_code_coverage')) {
    fwrite(STDERR, "xdebug is required for the clean runner\n");
    exit(3);
}

$mode = function_exists('xdebug_info') ? xdebug_info('mode') : array();
$coverageEnabled = is_array($mode) && in_array('coverage', $mode, true);

if ($coverageEnabled) {
    $flags = 0;
    if (defined('XDEBUG_CC_UNUSED')) {
        $flags |= XDEBUG_CC_UNUSED;
    }
    if (defined('XDEBUG_CC_DEAD_CODE')) {
        $flags |= XDEBUG_CC_DEAD_CODE;
    }
    xdebug_start_code_coverage($flags);

    register_shutdown_function(function () use ($coverageFile) {
        $coverage = xdebug_get_code_coverage();
        if (is_array($coverage)) {
            file_put_contents($coverageFile, (string) json_encode($coverage));
        }
    });
}

$scenarioFile = __DIR__ . '/scenarios/' . $scenario . '.php';
if (!is_file($scenarioFile)) {
    fwrite(STDERR, 'Unknown scenario: ' . $scenario . "\n");
    exit(2);
}

require $scenarioFile;
