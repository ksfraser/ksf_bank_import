<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support;

class FakeCommand implements \Ksfraser\FaBankImport\Contracts\Command
{
    /** @var string */
    public $nameValue;

    /** @var string */
    public $descriptionValue;

    /** @var string */
    public $helpValue;

    /** @var int */
    public $exitCode;

    /** @var \Throwable|null */
    public $error;

    /** @var array<int,array> */
    public $executedArguments = [];

    public function __construct(string $name = 'fake', string $description = 'Fake command', string $help = 'Fake help', int $exitCode = 0)
    {
        $this->nameValue = $name;
        $this->descriptionValue = $description;
        $this->helpValue = $help;
        $this->exitCode = $exitCode;
    }

    public function name(): string
    {
        return $this->nameValue;
    }

    public function description(): string
    {
        return $this->descriptionValue;
    }

    public function help(): string
    {
        return $this->helpValue;
    }

    public function execute(array $arguments = []): int
    {
        $this->executedArguments[] = $arguments;

        if ($this->error !== null) {
            throw $this->error;
        }

        return $this->exitCode;
    }
}
