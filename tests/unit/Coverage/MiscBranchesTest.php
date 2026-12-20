<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Application\Partner\KeywordExtractor;
use Ksfraser\FaBankImport\Commands\CommandDispatcher;
use Ksfraser\FaBankImport\Reporting\OperationReport;
use Ksfraser\FaBankImport\Services\ConfidenceEnhancer;
use Ksfraser\FaBankImport\Services\SupplierMatcher;
use Ksfraser\FaBankImport\Services\SupplierMatchingConfiguration;
use Ksfraser\FaBankImport\Transaction;
use Ksfraser\FaBankImport\Views\MatchingGLFactory;
use Ksfraser\FaBankImport\Views\MatchingGLS;
use Ksfraser\FaBankImport\Views\ProcessStatementsView;

class UnionCtorFixture
{
    public function __construct(\DateTime|\DateInterval $date)
    {
    }
}

class ConcreteTransactionFixture extends Transaction
{
    public function displayPartner()
    {
    }

    public function selectAndDisplayButton()
    {
    }
}

class MiscBranchesTest extends TestCase
{
    public function testKeywordExtractorReturnsPhrasesWhenNoWords(): void
    {
        $extractor = new KeywordExtractor();
        $result = $extractor->extract('Bank of Montreal,');
        $this->assertContains('Bank of Montreal', array_column($result, 'word'));
        $this->assertSame(array(), $extractor->extract(','));
    }

    public function testCommandDispatcherHandlesUnionTypedConstructor(): void
    {
        $dispatcher = new CommandDispatcher(new class {
            public function make($class)
            {
                return new $class();
            }
        });
        $method = new \ReflectionMethod(CommandDispatcher::class, 'commandNeedsRepository');
        $method->setAccessible(true);
        $this->assertFalse($method->invoke($dispatcher, UnionCtorFixture::class));
    }

    public function testOperationReportPercentileEmpty(): void
    {
        $report = (new \ReflectionClass(OperationReport::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(OperationReport::class, 'percentile');
        $method->setAccessible(true);
        $this->assertSame(0.0, $method->invoke($report, array(), 50));
    }

    public function testSupplierMatcherAutoAndManualDecision(): void
    {
        $matcher = new SupplierMatcher(
            new SupplierMatchingConfiguration(),
            $this->createMock(ConfidenceEnhancer::class)
        );
        $method = new \ReflectionMethod(SupplierMatcher::class, 'determineAutoMatchDecision');
        $method->setAccessible(true);
        $this->assertSame('no_match', $method->invoke($matcher, array()));
        $this->assertSame('auto', $method->invoke($matcher, array(1, 2)));
        $this->assertSame('manual', $method->invoke($matcher, array(1, 2, 3)));
    }

    public function testMatchedSupplierIdWithoutVendorListThrows(): void
    {
        $transaction = (new \ReflectionClass(ConcreteTransactionFixture::class))->newInstanceWithoutConstructor();
        $this->expectException(\Exception::class);
        $transaction->matchedSupplierId('x');
    }

    public function testMatchingGlFactoryConstructorAndMatchingGlsToHtml(): void
    {
        $factory = new MatchingGLFactory(new \stdClass());
        $this->assertInstanceOf(MatchingGLFactory::class, $factory);
        ob_start();
        $factory->toHtml();
        $this->assertSame('', ob_get_clean());

        $gls = (new \ReflectionClass(MatchingGLS::class))->newInstanceWithoutConstructor();
        $row = new class {
            public function toHtml(): void
            {
                echo 'gls';
            }
        };
        $property = new \ReflectionProperty(MatchingGLS::class, 'row');
        $property->setAccessible(true);
        $property->setValue($gls, $row);
        ob_start();
        $gls->toHtml();
        $this->assertSame('gls', ob_get_clean());
    }

    public function testProcessStatementsViewFormEnd(): void
    {
        $view = (new \ReflectionClass(ProcessStatementsView::class))->newInstanceWithoutConstructor();
        $method = new \ReflectionMethod(ProcessStatementsView::class, 'renderFormEnd');
        $method->setAccessible(true);
        $this->assertSame('</form>', $method->invoke($view));
    }

    public function testQfxFactoryUnknownThrowsAndShimsLoad(): void
    {
        require_once dirname(__DIR__, 3) . '/src/Ksfraser/FaBankImport/class.CibcQfxParser.php';
        require_once dirname(__DIR__, 3) . '/src/Ksfraser/FaBankImport/class.ManuQfxParser.php';
        require_once dirname(__DIR__, 3) . '/src/Ksfraser/FaBankImport/class.PcmcQfxParser.php';
        require_once dirname(__DIR__, 3) . '/src/Ksfraser/FaBankImport/class.QfxParserFactory.php';

        $this->assertInstanceOf(\CibcQfxParser::class, \QfxParserFactory::createParser('CIBC'));
        $this->expectException(\Exception::class);
        \QfxParserFactory::createParser('UNKNOWN');
    }
}
