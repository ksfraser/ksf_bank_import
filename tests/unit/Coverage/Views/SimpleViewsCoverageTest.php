<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Views;

use Ksfraser\FaBankImport\Views\AddNoButtonRow;
use Ksfraser\FaBankImport\Views\AddVendorButtonRow;
use Ksfraser\FaBankImport\Views\BiLineItemView;
use Ksfraser\FaBankImport\Views\HTML_ROW;
use Ksfraser\FaBankImport\Views\ProcessBothSidesButtonRow;
use Ksfraser\FaBankImport\Views\ProcessTransactionButtonRow;
use Ksfraser\FaBankImport\Views\SubmitButtonRow;
use Ksfraser\FaBankImport\Views\UnsetTransButtonRow;
use Ksfraser\HTML\HtmlElementInterface;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../LineItems/Support/legacy_model_stubs.php';
require_once __DIR__ . '/../../../../src/Ksfraser/FaBankImport/Views/LabelRowBase.php';

/**
 * Renderable line item model used by the small Views\BiLineItemView test.
 */
class CoverageRenderableLineItemModel extends \Ksfraser\FaBankImport\Model\BiLineItemModel
{
    public function __construct()
    {
    }

    public function getDate(): string
    {
        return '2020-01-01';
    }

    public function getDescription(): string
    {
        return 'Description';
    }

    public function getAmount(): float
    {
        return 12.5;
    }
}

/**
 * Label row fixture that sets the required properties before calling the base
 * constructor.
 */
class CoverageLabelRow extends \Ksfraser\HTML\LabelRowBase
{
    public function __construct($bi_lineitem)
    {
        $this->label = 'Label';
        $this->data = 'Data';
        parent::__construct($bi_lineitem);
    }
}

/**
 * Label row fixture that omits the data property.
 */
class CoverageLabelRowWithoutData extends \Ksfraser\HTML\LabelRowBase
{
    public function __construct($bi_lineitem)
    {
        $this->label = 'Label';
        parent::__construct($bi_lineitem);
    }
}

/**
 * Label row fixture that omits the label property.
 */
class CoverageLabelRowWithoutLabel extends \Ksfraser\HTML\LabelRowBase
{
    public function __construct($bi_lineitem)
    {
        $this->data = 'Data';
        parent::__construct($bi_lineitem);
    }
}

final class SimpleViewsCoverageTest extends TestCase
{
    /**
     * @param object $element
     * @return string
     */
    private function capture($element): string
    {
        ob_start();
        $element->toHtml();
        return (string) ob_get_clean();
    }

    public function testAddNoButtonRowRendersAndOutputs(): void
    {
        $row = new AddNoButtonRow(3);

        $this->assertStringContainsString('Add No', $row->getHtml());
        $this->assertStringContainsString('AddNo[3]', $this->capture($row));
    }

    public function testAddVendorButtonRowRendersAndOutputs(): void
    {
        $row = new AddVendorButtonRow(4);

        $this->assertStringContainsString('Add Vendor', $row->getHtml());
        $this->assertStringContainsString('AddVendor[4]', $this->capture($row));
    }

    public function testHtmlRowRendersAndOutputs(): void
    {
        $row = new HTML_ROW('Cell text');

        $this->assertStringContainsString('Cell text', $row->getHtml());
        $this->assertStringContainsString('Cell text', $this->capture($row));
    }

    public function testLabelRowBaseRendersRequiredProperties(): void
    {
        $row = new CoverageLabelRow(null);

        $this->assertInstanceOf(HtmlElementInterface::class, $row);
        $this->assertStringContainsString('Label', $row->getHtml());
        $this->assertStringContainsString('Data', $this->capture($row));
    }

    public function testLabelRowBaseThrowsWhenDataIsMissing(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('data MUST be set');

        new CoverageLabelRowWithoutData(null);
    }

    public function testLabelRowBaseThrowsWhenLabelIsMissing(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('label MUST be set');

        new CoverageLabelRowWithoutLabel(null);
    }

    public function testProcessBothSidesButtonRowRendersAndOutputs(): void
    {
        $row = new ProcessBothSidesButtonRow(5);

        $this->assertStringContainsString('ProcessBothSides[5]', $row->getHtml());
        $this->assertStringContainsString('ProcessBothSides[5]', $this->capture($row));
    }

    public function testSubmitButtonRowRendersAndOutputs(): void
    {
        $row = new SubmitButtonRow('save', 'Save');

        $this->assertStringContainsString('save', $row->getHtml());
        $this->assertStringContainsString('save', $this->capture($row));
    }

    public function testUnsetTransButtonRowRendersAndOutputs(): void
    {
        $row = new UnsetTransButtonRow(6, 99);

        $this->assertStringContainsString('UnsetTrans[6]', $row->getHtml());
        $this->assertStringContainsString('UnsetTrans[6]', $this->capture($row));
    }

    public function testProcessTransactionButtonRowRendersAndOutputs(): void
    {
        $row = new ProcessTransactionButtonRow(7);

        $this->assertStringContainsString('ProcessTransaction[7]', $row->getHtml());
        $this->assertStringContainsString('ProcessTransaction[7]', $this->capture($row));
    }

    public function testBiLineItemViewReturnsModelValues(): void
    {
        $view = new BiLineItemView(new CoverageRenderableLineItemModel());

        $this->assertSame(
            [
                'date' => '2020-01-01',
                'description' => 'Description',
                'amount' => 12.5,
            ],
            $view->render()
        );
    }
}
