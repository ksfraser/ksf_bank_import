<?php
declare(strict_types=1);

/**
 * Log through ksf_FA_Logging only when the module's configured threshold
 * allows the level.
 *
 * ksf_log() always dispatches the ksf_log hook, and the Logging module then
 * reads the threshold from the database. Checking here keeps debug-heavy
 * pages from paying that dispatch cost when debug is disabled.
 *
 * @param string $level   One of debug, info, warning, error, critical.
 * @param string $message Human-readable message.
 * @param array  $context Structured context.
 * @return void
 */
function bank_import_log(string $level, string $message, array $context = array()): void
{
    static $minLevel = null;

    if ($minLevel === null) {
        $minLevel = function_exists('ksf_get_min_log_level')
            ? ksf_get_min_log_level('bank_import')
            : 'info';
    }

    if (function_exists('ksf_log_level_passes') && !ksf_log_level_passes($level, $minLevel)) {
        return;
    }

    if (function_exists('ksf_log')) {
        ksf_log('bank_import', $level, $message, $context);
        return;
    }

    error_log('[bank_import] [' . $level . '] ' . $message . ' ' . json_encode($context));
}

/**
 * Whether a bank-import message should be surfaced in the UI.
 *
 * This uses ksf_FA_Logging's display_level, which is independent of the
 * recording threshold.
 *
 * @param string $level One of debug, info, warning, error, critical.
 * @return bool
 */
function bank_import_should_display(string $level): bool
{
    if (!function_exists('ksf_should_display')) {
        return false;
    }

    return ksf_should_display('bank_import', $level);
}

/**
 * Surface execution-tracking detail only when the module's display level
 * permits debug output.
 *
 * @param string $message Human-readable tracking message.
 * @param array  $context Structured context.
 * @return void
 */
function bank_import_display_debug(string $message, array $context = array()): void
{
    bank_import_log('debug', $message, $context);

    if (!bank_import_should_display('debug') || !function_exists('display_notification')) {
        return;
    }

    $detail = $context ? ' ' . json_encode($context) : '';
    display_notification(htmlspecialchars($message . $detail, ENT_QUOTES));
}
