<?php

declare(strict_types=1);

/**
 * Loads the legacy module_menu_view.php in isolation.
 *
 * It declares the same class name as the PSR-4 ModuleMenuView.php, so both
 * files cannot be loaded in one process.
 */

require KSF_COVERAGE_ROOT . '/src/Ksfraser/FaBankImport/Views/module_menu_view.php';

$view = new \Ksfraser\FaBankImport\Views\ModuleMenuView();

ob_start();
$view->renderMenu();
$html = (string) ob_get_clean();

echo json_encode([
    'length' => strlen($html),
    'has_process' => strpos($html, 'process_statements.php') !== false,
    'has_validate' => strpos($html, 'validate_gl_entries.php') !== false,
]) . "\n";
