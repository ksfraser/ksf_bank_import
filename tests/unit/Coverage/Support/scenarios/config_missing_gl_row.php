<?php

declare(strict_types=1);

/**
 * Exercises BankImportConfig::glAccountExists() when the chart lookup returns
 * no row at all, so setTransRefAccount() must reject the account.
 */

define('TB_PREF', '0_');

function db_escape($value)
{
    return "'" . $value . "'";
}

function db_query($sql, $error = null)
{
    return true;
}

function db_fetch($result)
{
    return false;
}

function set_company_pref($key, $value)
{
    $GLOBALS['__clean_prefs'][$key] = $value;
}

$GLOBALS['db'] = new \stdClass();

require KSF_COVERAGE_ROOT . '/src/Ksfraser/FaBankImport/Config/BankImportConfig.php';

$threw = false;
try {
    \Ksfraser\FaBankImport\Config\BankImportConfig::setTransRefAccount('9999');
} catch (\InvalidArgumentException $e) {
    $threw = true;
}

echo json_encode(['threw' => $threw]) . "\n";
