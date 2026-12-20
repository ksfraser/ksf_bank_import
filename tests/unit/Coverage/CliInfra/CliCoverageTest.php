<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra;

use Ksfraser\FaBankImport\Cli\Commands\TrainingCommand;
use Ksfraser\FaBankImport\Cli\Kernel;
use Ksfraser\FaBankImport\Exception\TrainingException;
use Ksfraser\FaBankImport\Infrastructure\Error\ErrorHandler;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakeCommand;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\FakeTrainingService;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support\RecordingLogger;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/FakeCommand.php';
require_once __DIR__ . '/Support/RecordingLogger.php';

class CliCoverageTest extends TestCase
{
    /** @var string */
    private $output = '';

    protected function setUp(): void
    {
        $this->output = '';
        ob_start();
    }

    protected function tearDown(): void
    {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
    }

    private function readOutput(): string
    {
        $output = (string) ob_get_clean();
        ob_start();

        return $output;
    }

    public function testKernelRegistersAndExecutesCommands(): void
    {
        $logger = new RecordingLogger();
        $kernel = new Kernel($logger);
        $command = new FakeCommand('fake', 'Fake description', 'Fake help', 7);

        $kernel->register($command);

        $this->assertSame(['fake' => $command], $kernel->commands());
        $this->assertSame(7, $kernel->execute('fake', ['--flag' => true]));
        $this->assertSame([['--flag' => true]], $command->executedArguments);
        $this->assertTrue($logger->hasLevel('debug'));
        $this->assertTrue($logger->hasLevel('info'));
    }

    public function testKernelShowsGeneralHelpWhenNoCommandIsGiven(): void
    {
        $kernel = new Kernel(new RecordingLogger());
        $kernel->register(new FakeCommand('fake', 'Fake description'));

        $this->assertSame(0, $kernel->runFromArgv(['app.php']));
        $output = $this->readOutput();
        $this->assertStringContainsString('Ksfraser Bank Import - CLI', $output);
        $this->assertStringContainsString('fake', $output);
    }

    public function testKernelShowsCommandHelp(): void
    {
        $kernel = new Kernel(new RecordingLogger());
        $kernel->register(new FakeCommand('fake', 'Fake description', 'Custom help'));

        $this->assertSame(0, $kernel->runFromArgv(['app.php', 'fake', '--help']));
        $this->assertStringContainsString('Custom help', $this->readOutput());

        $this->assertSame(127, $kernel->runFromArgv(['app.php', 'missing', 'help']));
        $this->assertStringContainsString('Unknown command: missing', $this->readOutput());

        $this->assertSame(127, $kernel->runFromArgv(['app.php', 'missing', '--help']));
        $this->assertStringContainsString('ERROR: Unknown command: missing', $this->readOutput());
    }

    public function testKernelParsesArgumentsAndExecutesViaArgv(): void
    {
        $kernel = new Kernel(new RecordingLogger());
        $command = new FakeCommand('fake');
        $kernel->register($command);

        $exitCode = $kernel->runFromArgv([
            'app.php',
            'fake',
            '--name=John',
            '--flag',
            '-x',
            'positional',
        ]);

        $this->assertSame(0, $exitCode);
        $this->assertSame(
            [
                [
                    '--name' => 'John',
                    '--flag' => true,
                    '-x' => true,
                    0 => 'positional',
                ],
            ],
            $command->executedArguments
        );
    }

    public function testKernelReturnsUnknownCommandForUnregisteredName(): void
    {
        $kernel = new Kernel(new RecordingLogger());

        $this->assertSame(127, $kernel->execute('missing'));
        $this->assertStringContainsString('Unknown command: missing', $this->readOutput());
    }

    public function testKernelCatchesCommandFailure(): void
    {
        $logger = new RecordingLogger();
        $kernel = new Kernel($logger);
        $command = new FakeCommand('broken');
        $command->error = new \RuntimeException('boom');
        $kernel->register($command);

        $this->assertSame(127, $kernel->runFromArgv(['app.php', 'broken']));
        $this->assertStringContainsString('FATAL ERROR: boom', $this->readOutput());
        $this->assertTrue($logger->hasLevel('critical'));
    }

    public function testTrainingCommandMetadataAndHelp(): void
    {
        $command = $this->makeTrainingCommand(new FakeTrainingService());

        $this->assertSame('train', $command->name());
        $this->assertSame('Build training data from historical partner transactions', $command->description());
        $this->assertStringContainsString('USAGE:', $command->help());
    }

    public function testTrainingCommandRunsSuccessfully(): void
    {
        $service = new FakeTrainingService();
        $logger = new RecordingLogger();
        $command = $this->makeTrainingCommand($service, $logger);

        $this->assertSame(0, $command->execute());

        $this->assertSame([false], $service->dryRunCalls);
        $output = $this->readOutput();
        $this->assertStringContainsString('Training Results', $output);
        $this->assertStringContainsString('Processed:  3', $output);
        $this->assertTrue($logger->hasLevel('info'));
    }

    public function testTrainingCommandSupportsDryRunAndQuietFlags(): void
    {
        $service = new FakeTrainingService();
        $command = $this->makeTrainingCommand($service);

        $this->assertSame(0, $command->execute(['--dry-run' => true, '--quiet' => true]));

        $this->assertSame([true], $service->dryRunCalls);
        $this->assertSame('', $this->readOutput());
    }

    public function testTrainingCommandSupportsShortFlagAliases(): void
    {
        $service = new FakeTrainingService();
        $command = $this->makeTrainingCommand($service);

        $this->assertSame(0, $command->execute(['dry-run' => true, 'quiet' => true]));

        $this->assertSame([true], $service->dryRunCalls);
        $this->assertSame('', $this->readOutput());
    }

    public function testTrainingCommandDryRunPrintsNote(): void
    {
        $service = new FakeTrainingService();
        $command = $this->makeTrainingCommand($service);

        $this->assertSame(0, $command->execute(['--dry-run' => true]));
        $this->assertSame([true], $service->dryRunCalls);
        $this->assertStringContainsString('NOTE: Changes were not persisted (dry-run mode)', $this->readOutput());
    }

    public function testTrainingCommandHandlesTrainingException(): void
    {
        $service = new FakeTrainingService();
        $service->error = new TrainingException('training failed');
        $logger = new RecordingLogger();
        $command = $this->makeTrainingCommand($service, $logger);

        $this->assertSame(1, $command->execute());
        $this->assertStringContainsString('Training failed: training failed', $this->readOutput());
        $this->assertTrue($logger->hasLevel('error'));
    }

    public function testTrainingCommandHandlesUnexpectedException(): void
    {
        $service = new FakeTrainingService();
        $service->error = new \RuntimeException('unexpected');
        $logger = new RecordingLogger();
        $command = $this->makeTrainingCommand($service, $logger);

        $this->assertSame(2, $command->execute());
        $this->assertStringContainsString('Unexpected error: unexpected', $this->readOutput());
        $this->assertTrue($logger->hasLevel('critical'));
    }

    private function makeTrainingCommand(FakeTrainingService $service, RecordingLogger $logger = null): TrainingCommand
    {
        if ($logger === null) {
            $logger = new RecordingLogger();
        }

        return new TrainingCommand($service, $logger, new ErrorHandler($logger));
    }
}
