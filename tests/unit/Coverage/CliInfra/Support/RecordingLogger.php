<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support;

class RecordingLogger implements \Ksfraser\FaBankImport\Contracts\Logger
{
    /** @var array<int,array{level:string,message:string,context:array}> */
    public $entries = [];

    public function emergency(string $message, array $context = []): void
    {
        $this->record('emergency', $message, $context);
    }

    public function alert(string $message, array $context = []): void
    {
        $this->record('alert', $message, $context);
    }

    public function critical(string $message, array $context = []): void
    {
        $this->record('critical', $message, $context);
    }

    public function error(string $message, array $context = []): void
    {
        $this->record('error', $message, $context);
    }

    public function warning(string $message, array $context = []): void
    {
        $this->record('warning', $message, $context);
    }

    public function notice(string $message, array $context = []): void
    {
        $this->record('notice', $message, $context);
    }

    public function info(string $message, array $context = []): void
    {
        $this->record('info', $message, $context);
    }

    public function debug(string $message, array $context = []): void
    {
        $this->record('debug', $message, $context);
    }

    public function log(string $level, string $message, array $context = []): void
    {
        $this->record($level, $message, $context);
    }

    private function record(string $level, string $message, array $context): void
    {
        $this->entries[] = [
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ];
    }

    public function hasLevel(string $level): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry['level'] === $level) {
                return true;
            }
        }

        return false;
    }
}

class FakeTrainingService implements \Ksfraser\FaBankImport\Contracts\TrainingService
{
    /** @var array<string,int> */
    public $result = [
        'processed' => 3,
        'learned' => 2,
        'skipped' => 1,
    ];

    /** @var \Throwable|null */
    public $error;

    /** @var array<int,bool> */
    public $dryRunCalls = [];

    public function buildTrainingData(bool $dryRun = false): array
    {
        $this->dryRunCalls[] = $dryRun;

        if ($this->error !== null) {
            throw $this->error;
        }

        return $this->result;
    }
}
