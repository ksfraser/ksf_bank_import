<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Support;

use PHPUnit\Framework\TestCase;
use SebastianBergmann\CodeCoverage\RawCodeCoverageData;

/**
 * Runs a scenario in a clean PHP process (no bootstrap, no FAMock) and merges
 * the child process's Xdebug coverage into the running PHPUnit run.
 */
final class CleanScenario
{
    /** @var string */
    private $coverageFile;

    /** @var string */
    private $stdout = '';

    /** @var string */
    private $stderr = '';

    /** @var int */
    private $exitCode = 0;

    public function __construct()
    {
        $this->coverageFile = (string) tempnam(sys_get_temp_dir(), 'ksf_clean_cov_');
    }

    public function __destruct()
    {
        if (is_file($this->coverageFile)) {
            @unlink($this->coverageFile);
        }
    }

    /**
     * @param string $scenario Scenario name under Support/scenarios.
     * @param array $args Extra command line arguments.
     * @return self
     */
    public function run(string $scenario, array $args = []): self
    {
        $root = dirname(__DIR__, 4);

        $command = escapeshellarg(PHP_BINARY);
        $command .= ' -d xdebug.mode=coverage';
        $command .= ' -d display_errors=1';
        $command .= ' -d error_reporting=' . E_ALL;
        $command .= ' ' . escapeshellarg(__DIR__ . '/clean_runner.php');
        $command .= ' ' . escapeshellarg($scenario);
        $command .= ' ' . escapeshellarg($this->coverageFile);
        foreach ($args as $arg) {
            $command .= ' ' . escapeshellarg((string) $arg);
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $pipes = [];
        $process = proc_open($command, $descriptors, $pipes, $root);
        if (!is_resource($process)) {
            throw new \RuntimeException('Unable to start the clean scenario.');
        }

        fclose($pipes[0]);
        $this->stdout = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $this->stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $this->exitCode = proc_close($process);

        return $this;
    }

    public function getStdout(): string
    {
        return $this->stdout;
    }

    public function getStderr(): string
    {
        return $this->stderr;
    }

    public function getOutput(): string
    {
        return $this->stdout . $this->stderr;
    }

    public function getExitCode(): int
    {
        return $this->exitCode;
    }

    /**
     * Decode the last JSON line emitted by the scenario, ignoring FA/UI log
     * output and PHP warnings that may share stdout.
     *
     * @return array|null
     */
    public function getJson(): ?array
    {
        $lines = preg_split('/\R/', trim($this->stdout));
        if (!is_array($lines)) {
            return null;
        }

        for ($i = count($lines) - 1; $i >= 0; $i--) {
            $line = trim((string) $lines[$i]);
            if ($line === '' || $line[0] !== '{') {
                continue;
            }
            $decoded = json_decode($line, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    public function getCoverage(): array
    {
        if (!is_file($this->coverageFile)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($this->coverageFile), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param TestCase $test
     * @param array $mapped Optional replacement coverage map.
     * @return bool
     */
    public function mergeCoverage(TestCase $test, array $mapped = []): bool
    {
        $raw = empty($mapped) ? $this->getCoverage() : $mapped;
        if (empty($raw)) {
            return false;
        }

        $result = $test->getTestResultObject();
        if ($result === null) {
            return false;
        }

        $coverage = $result->getCodeCoverage();
        if ($coverage === null) {
            return false;
        }

        $coverage->append(
            RawCodeCoverageData::fromXdebugWithoutPathCoverage($raw),
            get_class($test) . '::' . $test->getName()
        );

        return true;
    }
}
