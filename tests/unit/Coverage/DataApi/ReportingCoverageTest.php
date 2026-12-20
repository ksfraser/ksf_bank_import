<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

use DateTime;
use Ksfraser\FaBankImport\Reporting\MatchingReport;
use Ksfraser\FaBankImport\Reporting\OperationReport;
use Ksfraser\FaBankImport\Reporting\ReportingService;
use PHPUnit\Framework\TestCase;

final class ReportingCoverageTest extends TestCase
{
    public function testGetReportsAfterFilters(): void
    {
        $service = new ReportingService();
        $service->recordMatches(array(
            MatchingReport::success('T1', 1, 90.0),
            MatchingReport::failed('T2', 'no match'),
        ));

        $all = $service->getReportsAfter(new DateTime('-1 day'));
        $none = $service->getReportsAfter(new DateTime('+1 day'));

        $this->assertCount(2, $all);
        $this->assertCount(0, $none);
    }

    public function testPercentileGuardWhenNoSuccessfulConfidence(): void
    {
        $report = new OperationReport(array(
            MatchingReport::failed('T1', 'nope'),
        ));

        $percentiles = $report->getConfidencePercentiles();

        $this->assertSame(0.0, $percentiles['p90']);
        $this->assertSame(0.0, $percentiles['p99'] ?? 0.0);
    }

    public function testRuleEffectivenessCoversFailureBranch(): void
    {
        $report = new OperationReport(array(
            MatchingReport::success('T1', 1, 90.0, array('AmountRule' => 10)),
            MatchingReport::uncertain('T2', 2, 40.0, 'weak', array('AmountRule' => 2)),
        ));

        $stats = $report->getRuleEffectiveness();

        $this->assertSame(2, $stats['AmountRule']['firing_count']);
        $this->assertEqualsWithDelta(10.0, $stats['AmountRule']['avg_when_successful'], 0.001);
        $this->assertEqualsWithDelta(2.0, $stats['AmountRule']['avg_when_failed'], 0.001);
        $this->assertSame('AmountRule', $report->getMostImpactfulRule());
    }

    public function testRuleEffectivenessNoFailuresUsesZero(): void
    {
        $report = new OperationReport(array(
            MatchingReport::success('T1', 1, 90.0, array('Rule' => 5)),
        ));

        $stats = $report->getRuleEffectiveness();

        $this->assertSame(0.0, $stats['Rule']['avg_when_failed']);
    }
}
