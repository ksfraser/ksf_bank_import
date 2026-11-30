<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Controllers;

require_once __DIR__ . '/Support/fetch_rows_stubs.php';
require_once __DIR__ . '/../../../../src/Ksfraser/FaBankImport/Controllers/BankImportController.php';

use Ksfraser\FaBankImport\Controller\BankImportController as LegacyController;
use Ksfraser\FaBankImport\Controllers\BankImportController_MVC as MvcController;
use PHPUnit\Framework\TestCase;

/**
 * Covers the fetchRows() normalisation branches of both controller copies.
 *
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 */
final class BankImportControllerFetchRowsTest extends TestCase
{
    public function testLegacyControllerNormalisesEveryResultShape(): void
    {
        $controller = (new \ReflectionClass(LegacyController::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(LegacyController::class, 'fetchRows');
        $method->setAccessible(true);

        $this->assertSame(array(array('id' => 1)), $method->invoke($controller, array(array('id' => 1))));
        $this->assertSame(array(), $method->invoke($controller, false));
        $this->assertSame(array(), $method->invoke($controller, null));

        \Ksfraser\FaBankImport\Controller\FetchRowsState::reset(array(array('id' => 2), array('id' => 3)));
        $this->assertSame(array(array('id' => 2), array('id' => 3)), $method->invoke($controller, new \stdClass()));
    }

    public function testMvcControllerNormalisesEveryResultShape(): void
    {
        $controller = (new \ReflectionClass(MvcController::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(MvcController::class, 'fetchRows');
        $method->setAccessible(true);

        $this->assertSame(array(array('id' => 1)), $method->invoke($controller, array(array('id' => 1))));
        $this->assertSame(array(), $method->invoke($controller, false));
        $this->assertSame(array(), $method->invoke($controller, null));

        \Ksfraser\FaBankImport\Controllers\FetchRowsState::reset(array(array('id' => 4)));
        $this->assertSame(array(array('id' => 4)), $method->invoke($controller, new \stdClass()));
    }
}
