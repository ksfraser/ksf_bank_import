<?php

declare(strict_types=1);

/**
 * Exercises SupplierDataProvider's get_supplier_details_all() row-shape
 * branches: object row, non-array row, missing id, and a valid array row.
 *
 * The clean runner does not load Composer/FAMock, so the scenario publishes
 * its own get_supplier_details_all() and db_fetch().
 */

define('TB_PREF', '0_');

$GLOBALS['__supplier_detail_rows'] = [
    (object) ['supplier_id' => 7, 'supp_name' => 'Object Supplier', 'supp_ref' => 'S7'],
    'not-a-row',
    ['supp_name' => 'Missing Id'],
    ['supplier_id' => 9, 'supp_name' => 'Array Supplier', 'supp_ref' => 'S9'],
];

if (!function_exists('get_supplier_details_all')) {
    function get_supplier_details_all()
    {
        return new ArrayIterator($GLOBALS['__supplier_detail_rows']);
    }
}

if (!function_exists('db_fetch')) {
    function db_fetch($result)
    {
        $position = (int) ($GLOBALS['__supplier_detail_pos'] ?? 0);
        $rows = $GLOBALS['__supplier_detail_rows'];
        if ($position >= count($rows)) {
            $GLOBALS['__supplier_detail_pos'] = 0;
            return false;
        }
        $GLOBALS['__supplier_detail_pos'] = $position + 1;
        return $rows[$position];
    }
}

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

$suppliers = \Ksfraser\FaBankImport\Views\DataProviders\SupplierDataProvider::getInstance();

echo json_encode(['supplier_count' => $suppliers->getCount()]) . "\n";
