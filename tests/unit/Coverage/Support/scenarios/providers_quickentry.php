<?php

declare(strict_types=1);

/**
 * Exercises QuickEntryDataProvider without FAMock's QE_DEPOSIT/QE_PAYMENT
 * definitions, covering the module's own constant fallbacks.
 */

spl_autoload_register(function ($class) {
    $prefix = 'Ksfraser\\FaBankImport\\';
    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $file = KSF_COVERAGE_ROOT . '/src/' . str_replace('\\', '/', $class) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

if (defined('QE_DEPOSIT') || defined('QE_PAYMENT')) {
    fwrite(STDERR, "QE constants must not be pre-defined\n");
    exit(1);
}

$deposit = \Ksfraser\FaBankImport\Views\DataProviders\QuickEntryDataProvider::forDeposit();
$payment = \Ksfraser\FaBankImport\Views\DataProviders\QuickEntryDataProvider::forPayment();

echo json_encode([
    'deposit_defined' => defined('QE_DEPOSIT'),
    'payment_defined' => defined('QE_PAYMENT'),
    'same' => $deposit === $payment,
]) . "\n";
