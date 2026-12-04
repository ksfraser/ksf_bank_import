<?php

declare(strict_types=1);

namespace Tests\Unit\Cli;

use Ksfraser\FaBankImport\Cli\Commands\PostingCommand;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\PostingRequestDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\PostingResultDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IPostingOrchestratorService;
use Ksfraser\FaBankImport\Infrastructure\Error\ErrorHandler;
use Ksfraser\FaBankImport\Infrastructure\Logger\NullLogger;
use PHPUnit\Framework\TestCase;

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class PostingCommandTest extends TestCase
{
    public function testNameDescriptionAndHelp(): void
    {
        $command = new PostingCommand(new FakePostingOrchestrator([]), new NullLogger(), new ErrorHandler(new NullLogger()));

        $this->assertSame('post', $command->name());
        $this->assertStringContainsString('approved', $command->description());
        $this->assertStringContainsString('USAGE', $command->help());
    }

    public function testExecuteReportsResultsAndUsesLimit(): void
    {
        $orchestrator = new FakePostingOrchestrator([
            PostingResultDTO::posted(1, 10),
            PostingResultDTO::skipped(2, 'REJECTED'),
            PostingResultDTO::held(3, 'PENDING'),
            PostingResultDTO::error(4, 'boom'),
        ]);
        $command = new PostingCommand($orchestrator, new NullLogger(), new ErrorHandler(new NullLogger()));

        $exit = $command->execute(['--limit' => '250']);

        $this->assertSame(1, $exit);
        $this->assertSame(250, $orchestrator->lastLimit);
    }

    public function testExecuteReturnsZeroWhenNoFailures(): void
    {
        $orchestrator = new FakePostingOrchestrator([
            PostingResultDTO::posted(1, 10),
            PostingResultDTO::skipped(2, 'REJECTED'),
            PostingResultDTO::held(3, 'PENDING'),
        ]);
        $command = new PostingCommand($orchestrator, new NullLogger(), new ErrorHandler(new NullLogger()));

        $this->assertSame(0, $command->execute([]));
        $this->assertSame(100, $orchestrator->lastLimit);
    }

    public function testInvalidAndOutOfRangeLimitsFallBack(): void
    {
        $orchestrator = new FakePostingOrchestrator([]);
        $command = new PostingCommand($orchestrator, new NullLogger(), new ErrorHandler(new NullLogger()));

        $command->execute(['--limit' => 'not-a-number']);
        $this->assertSame(100, $orchestrator->lastLimit);

        $command->execute(['limit' => '0']);
        $this->assertSame(1, $orchestrator->lastLimit);
    }

    public function testExecuteReturnsFatalCodeWhenOrchestratorThrows(): void
    {
        $orchestrator = new FakePostingOrchestrator([]);
        $orchestrator->throwOnBatch = true;
        $command = new PostingCommand($orchestrator, new NullLogger(), new ErrorHandler(new NullLogger()));

        $this->assertSame(2, $command->execute([]));
    }
}

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class FakePostingOrchestrator implements IPostingOrchestratorService
{
    /** @var PostingResultDTO[] */
    private $results;

    /** @var int */
    public $lastLimit = 0;

    /** @var bool */
    public $throwOnBatch = false;

    /**
     * @param PostingResultDTO[] $results
     */
    public function __construct(array $results)
    {
        $this->results = $results;
    }

    public function executePosting(PostingRequestDTO $request): PostingResultDTO
    {
        return PostingResultDTO::held($request->duplicateId, 'fake');
    }

    public function executeBatch(int $limit = 1000): array
    {
        $this->lastLimit = $limit;

        if ($this->throwOnBatch) {
            throw new \RuntimeException('batch failed');
        }

        return $this->results;
    }

    public function getPostingStatus(int $duplicateId): PostingResultDTO
    {
        return PostingResultDTO::held($duplicateId, 'fake');
    }
}
