<?php
declare(strict_types=1);

/**
 * Render the bank-import module menu without assuming a case-sensitive path
 * or a particular namespace.
 *
 * The deployed module has a lowercase views/module_menu_view.php in the
 * Views namespace; the dev tree also carries the PSR-4 successor and an
 * uppercase compatibility shim. Linux treats Views/ and views/ as different
 * paths, so the page must probe the candidates instead of hardcoding one.
 *
 * @param string $moduleDir Absolute path to the bank_import module root.
 * @return void
 */
function bank_import_render_module_menu(string $moduleDir): void
{
    static $rendered = false;

    if ($rendered) {
        return;
    }

    $candidates = array(
        array($moduleDir . '/Views/module_menu_view.php', 'Views\\ModuleMenuView'),
        array($moduleDir . '/views/module_menu_view.php', 'Views\\ModuleMenuView'),
        array($moduleDir . '/src/Ksfraser/FaBankImport/Views/ModuleMenuView.php', 'Ksfraser\\FaBankImport\\Views\\ModuleMenuView'),
        array($moduleDir . '/src/Ksfraser/FaBankImport/Views/module_menu_view.php', 'Ksfraser\\FaBankImport\\Views\\ModuleMenuView'),
    );

    foreach ($candidates as $candidate) {
        list($file, $class) = $candidate;

        if (!is_file($file)) {
            continue;
        }

        require_once $file;

        if (!class_exists($class)) {
            continue;
        }

        $menu = new $class();
        if (method_exists($menu, 'renderMenu')) {
            $menu->renderMenu();
            $rendered = true;
            return;
        }
    }

    $message = 'Bank Import module menu is unavailable: ModuleMenuView was not found.';
    if (function_exists('display_warning')) {
        display_warning($message);
    }
    if (!function_exists('bank_import_log')) {
        require_once __DIR__ . '/logging.inc';
    }
    bank_import_log('warning', $message, array('module_dir' => $moduleDir));
}
