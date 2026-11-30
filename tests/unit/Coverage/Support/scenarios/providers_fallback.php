<?php

declare(strict_types=1);

/**
 * Exercises the direct-database fallbacks in CustomerDataProvider and
 * SupplierDataProvider, plus the defensive row-shape branches in the
 * supplier fallback.
 *
 * The clean runner deliberately does not load Composer, so FAMock's
 * get_customer_details_all()/get_supplier_details_all() do not exist and the
 * providers take their fallback paths.
 */

define('TB_PREF', '0_');

$GLOBALS['__clean_rows'] = [
    'customers' => [
        ['debtor_no' => 1, 'name' => 'Customer One', 'debtor_ref' => 'C1', 'address' => 'A', 'email' => 'c1@example.com', 'inactive' => 0],
        ['debtor_no' => 2, 'name' => 'Customer Two', 'debtor_ref' => 'C2', 'address' => 'B', 'email' => 'c2@example.com', 'inactive' => 0],
    ],
    'branches' => [
        ['branch_code' => 'BR1', 'debtor_no' => 1, 'br_name' => 'Branch One', 'br_address' => 'A1', 'contact_name' => 'One', 'email' => 'b1@example.com', 'inactive' => 0],
        ['branch_code' => 'BR2', 'debtor_no' => 1, 'br_name' => 'Branch Two', 'br_address' => 'A2', 'contact_name' => 'Two', 'email' => 'b2@example.com', 'inactive' => 0],
    ],
    'suppliers' => [
        (object) ['supplier_id' => 7, 'supp_name' => 'Object Supplier', 'supp_ref' => 'S7'],
        'not-a-row',
        ['supp_name' => 'Missing Id'],
        ['supplier_id' => 9, 'supp_name' => 'Array Supplier', 'supp_ref' => 'S9', 'address' => 'C', 'email' => 's9@example.com', 'inactive' => 0],
    ],
];

if (!function_exists('db_query')) {
    function db_query($sql, $error = null)
    {
        $GLOBALS['__clean_last_sql'] = (string) $sql;
        return 'clean-result';
    }
}

if (!function_exists('db_fetch')) {
    function db_fetch($result)
    {
        $sql = (string) ($GLOBALS['__clean_last_sql'] ?? '');
        if (strpos($sql, 'cust_branch') !== false) {
            $key = 'branches';
        } elseif (strpos($sql, 'debtors_master') !== false) {
            $key = 'customers';
        } elseif (strpos($sql, 'suppliers') !== false) {
            $key = 'suppliers';
        } else {
            return false;
        }

        $positionKey = '__clean_pos_' . $key;
        $position = (int) ($GLOBALS[$positionKey] ?? 0);
        $rows = $GLOBALS['__clean_rows'][$key] ?? [];
        if ($position >= count($rows)) {
            $GLOBALS[$positionKey] = 0;
            return false;
        }

        $GLOBALS[$positionKey] = $position + 1;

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

$customers = \Ksfraser\FaBankImport\Views\DataProviders\CustomerDataProvider::getInstance();
$customerCount = $customers->getCount();
$branches = $customers->getBranches(1);
$branch = $customers->getBranch(1, 'BR2');

$suppliers = \Ksfraser\FaBankImport\Views\DataProviders\SupplierDataProvider::getInstance();
$supplierCount = $suppliers->getCount();

echo json_encode([
    'customer_count' => $customerCount,
    'branch_count' => count($branches),
    'branch_name' => $branch['br_name'] ?? null,
    'supplier_count' => $supplierCount,
]) . "\n";
