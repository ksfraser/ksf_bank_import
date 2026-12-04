<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Cli\Commands;

use Ksfraser\FaBankImport\Contracts\Command;
use Ksfraser\FaBankImport\Contracts\Logger;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IPostingOrchestratorService;
use Ksfraser\FaBankImport\Infrastructure\Error\ErrorHandler;

/**
 * CLI command that posts approved duplicates to the main transaction table.
 *
 * This is the production entry point for FUT-015: it constructs no services
 * itself, it simply drives PostingOrchestratorService over the approved queue.
 *
 * Usage:
 *   php app.php post [--limit=100]
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class PostingCommand implements Command
{
    /** @var IPostingOrchestratorService */
    private $orchestrator;

    /** @var Logger */
    private $logger;

    /** @var ErrorHandler */
    private $errorHandler;

    /**
     * @param IPostingOrchestratorService $orchestrator
     * @param Logger $logger
     * @param ErrorHandler $errorHandler
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function __construct(
        IPostingOrchestratorService $orchestrator,
        Logger $logger,
        ErrorHandler $errorHandler
    ) {
        $this->orchestrator = $orchestrator;
        $this->logger = $logger;
        $this->errorHandler = $errorHandler;
    }

    /**
     * @return string
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function name(): string
    {
        return 'post';
    }

    /**
     * @return string
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function description(): string
    {
        return 'Post approved duplicate transactions to the main ledger';
    }

    /**
     * @param array<string, mixed> $arguments
     * @return int
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function execute(array $arguments = []): int
    {
        $limit = $this->parseLimit($arguments);

        try {
            $results = $this->errorHandler->handle(
                function () use ($limit) {
                    return $this->orchestrator->executeBatch($limit);
                },
                'posting approved duplicates'
            );

            $posted = 0;
            $failed = 0;
            $skipped = 0;
            $held = 0;

            foreach ($results as $result) {
                if ($result->isSuccessful()) {
                    $posted++;
                } elseif ($result->isFailed()) {
                    $failed++;
                    echo sprintf(
                        "  duplicate %d: %s\n",
                        $result->duplicateId,
                        (string) $result->errorMessage
                    );
                } elseif ($result->isSkipped()) {
                    $skipped++;
                } else {
                    $held++;
                }
            }

            echo "\nPosting Results:\n";
            echo "  Approved queue limit: {$limit}\n";
            echo "  Posted:               {$posted}\n";
            echo "  Skipped:              {$skipped}\n";
            echo "  Held:                 {$held}\n";
            echo "  Failed:               {$failed}\n\n";

            $this->logger->info('Posting command completed', [
                'limit' => $limit,
                'posted' => $posted,
                'skipped' => $skipped,
                'held' => $held,
                'failed' => $failed,
            ]);

            return $failed > 0 ? 1 : 0;
        } catch (\Throwable $e) {
            $this->errorHandler->logException($e, 'in posting command');
            echo "\nERROR: Posting failed: " . $e->getMessage() . "\n\n";

            return 2;
        }
    }

    /**
     * @return string
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function help(): string
    {
        return <<<'HELP'
Post approved duplicate transactions to the main ledger.

USAGE:
  php app.php post [OPTIONS]

OPTIONS:
  --limit=N      Maximum number of approved duplicates to process (default: 100)
  --help         Show this help message

DESCRIPTION:
  Loads APPROVED duplicates, checks posting eligibility, copies eligible rows
  into bi_transactions, and records posting outcomes in the audit log.
  SKIP results are archived; HOLD results remain queued for manual review.

EXAMPLES:
  php app.php post
  php app.php post --limit=250
HELP;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return int
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    private function parseLimit(array $arguments): int
    {
        $raw = $arguments['--limit'] ?? $arguments['limit'] ?? 100;

        if (!is_numeric($raw)) {
            return 100;
        }

        return max(1, min(10000, (int) $raw));
    }
}
