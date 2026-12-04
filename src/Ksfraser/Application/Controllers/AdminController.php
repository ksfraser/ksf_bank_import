<?php
// @BABOK Referenced in RTM (FR-001 through FR-012, ARCH-001 through ARCH-010, BR-001 through BR-012) */
/** @BABOK See docs/Requirements/ for module coverage tracking */

namespace Ksfraser\Application\Controllers;

use Ksfraser\Application\Services\PerformanceMonitor;
use Ksfraser\Application\Services\MetricsAggregator;
use Ksfraser\Application\Config\Config;

/**
 * @BABOK FR-PROC-001 | BR-PROC-001 | UAT-PROC-001
 */
class AdminController extends AbstractController
{
    private $monitor;
    private $aggregator;

    /**
 * @BABOK FR-PROC-001 | BR-PROC-001 | UAT-PROC-001
     */
    public function __construct()
    {
        parent::__construct();
        $this->monitor = PerformanceMonitor::getInstance();
        $config = Config::getInstance();
        $this->aggregator = new MetricsAggregator($config->get('logging.path'));
    }

    /**
 * @BABOK FR-PROC-001 | BR-PROC-001 | UAT-PROC-001
     */
    public function dashboard(): void
    {
        $metrics = [
            'transaction_processing' => $this->monitor->getAverageMetrics('process_transaction', 60),
            'list_view' => $this->monitor->getAverageMetrics('list_transactions', 60)
        ];

        // Get historical trends
        $trends = $this->aggregator->getHistoricalTrends('process_transaction', 7);

        $this->render('admin/dashboard', [
            'metrics' => $metrics,
            'trends' => $trends
        ]);
    }

    /**
 * @BABOK FR-PROC-001 | BR-PROC-001 | UAT-PROC-001
     */
    public function performanceReport(): void
    {
        $startDate = $this->request->getQuery('start_date', date('Y-m-d', strtotime('-7 days')));
        $endDate = $this->request->getQuery('end_date', date('Y-m-d'));

        $metrics = $this->aggregator->aggregateMetrics($startDate, $endDate);
        $anomalies = $this->aggregator->detectPerformanceAnomalies($metrics);

        $data = [
            'date_range' => [
                'start' => $startDate,
                'end' => $endDate
            ],
            'metrics' => $metrics,
            'anomalies' => $anomalies
        ];

        if ($this->request->getQuery('format') === 'json') {
            $this->json($data);
            return;
        }

        $this->render('admin/performance_report', $data);
    }

    /**
 * @BABOK FR-PROC-001 | BR-PROC-001 | UAT-PROC-001
     */
    public function exportMetrics(): void
    {
        $startDate = $this->request->getQuery('start_date', date('Y-m-d', strtotime('-30 days')));
        $endDate = $this->request->getQuery('end_date', date('Y-m-d'));

        $metrics = $this->aggregator->aggregateMetrics($startDate, $endDate);

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="performance_metrics.csv"');

        $output = fopen('php://output', 'w');
        fputcsv($output, ['Metric', 'Count', 'Avg Time (ms)', 'Avg Memory (KB)', 'Max Time (ms)', 'Max Memory (KB)']);

        foreach ($metrics as $name => $metric) {
            fputcsv($output, [
                $name,
                $metric['count'],
                number_format($metric['avg_time'] * 1000, 2),
                number_format($metric['avg_memory'] / 1024, 2),
                number_format($metric['max_time'] * 1000, 2),
                number_format($metric['max_memory'] / 1024, 2)
            ]);
        }

        fclose($output);
    }

    /**
 * @BABOK FR-PROC-001 | BR-PROC-001 | UAT-PROC-001
     */
    public function anomalyReport(): void
    {
        $days = (int)$this->request->getQuery('days', '7');
        $threshold = (float)$this->request->getQuery('threshold', '2.0');

        $endDate = date('Y-m-d');
        $startDate = date('Y-m-d', strtotime("-{$days} days"));

        $metrics = $this->aggregator->aggregateMetrics($startDate, $endDate);
        $anomalies = $this->aggregator->detectPerformanceAnomalies($metrics, $threshold);

        if ($this->request->getQuery('format') === 'json') {
            $this->json(['anomalies' => $anomalies]);
            return;
        }

        $this->render('admin/anomaly_report', [
            'anomalies' => $anomalies,
            'days' => $days,
            'threshold' => $threshold
        ]);
    }

    /**
     * Keyword weight configuration admin screen.
     *
     * GET: render the form with current field/position weights.
     * POST: save updated weights to Config.
     *
     * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
     */
    public function keywordWeights(): void
    {
        $config = Config::getInstance();
        $message = null;

        if ($this->request->isPost()) {
            // Save field weights
            $fieldKeys = ['merchant', 'category', 'memo', 'account', 'title', 'default'];
            $fieldWeights = [];
            foreach ($fieldKeys as $key) {
                $val = (float) ($_POST['field_weight_' . $key] ?? 1.0);
                $fieldWeights[$key] = $val;
            }
            $config->set('keyword_weights.fields', $fieldWeights);

            // Save position weights
            $positionWeights = [];
            $positionWeights[0] = (float) ($_POST['position_weight_0'] ?? 1.0);
            $positionWeights[1] = (float) ($_POST['position_weight_1'] ?? 1.0);
            $positionWeights['default'] = (float) ($_POST['position_weight_default'] ?? 1.0);
            $config->set('keyword_weights.positions', $positionWeights);

            $message = 'Keyword weights saved.';
        }

        $currentFields = $config->get('keyword_weights.fields', [
            'merchant' => 2.0,
            'category' => 1.5,
            'memo' => 1.0,
            'account' => 1.0,
            'title' => 1.0,
            'default' => 1.0,
        ]);
        $currentPositions = $config->get('keyword_weights.positions', [
            0 => 2.0,
            1 => 1.5,
            'default' => 1.0,
        ]);

        $this->render('admin/keyword_weights', [
            'message' => $message,
            'fields' => $currentFields,
            'positions' => $currentPositions,
        ]);
    }
}
