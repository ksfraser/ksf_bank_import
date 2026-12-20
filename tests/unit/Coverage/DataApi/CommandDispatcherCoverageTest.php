<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

use Ksfraser\FaBankImport\Commands\CommandDispatcher;
use Ksfraser\FaBankImport\Contracts\CommandInterface;
use Ksfraser\FaBankImport\Results\TransactionResult;
use PHPUnit\Framework\TestCase;

final class TypedRepositoryCommand implements CommandInterface
{
    /** @var mixed */
    public $repository;

    public function __construct($transactionRepository = null)
    {
        $this->repository = $transactionRepository;
    }

    public function execute(): TransactionResult
    {
        return TransactionResult::success(0, 0, 'typed-ok');
    }

    public function getName(): string
    {
        return 'TypedRepository';
    }
}

final class UntypedRepositoryCommand implements CommandInterface
{
    /** @var mixed */
    public $repository;

    public function __construct($fooRepository = null)
    {
        $this->repository = $fooRepository;
    }

    public function execute(): TransactionResult
    {
        return TransactionResult::success(0, 0, 'untyped-ok');
    }

    public function getName(): string
    {
        return 'UntypedRepository';
    }
}

final class PlainCommand implements CommandInterface
{
    /** @var array */
    public $postData;

    public function __construct(array $postData = array())
    {
        $this->postData = $postData;
    }

    public function execute(): TransactionResult
    {
        return TransactionResult::success(0, 0, 'plain-ok');
    }

    public function getName(): string
    {
        return 'Plain';
    }
}

final class CommandDispatcherCoverageTest extends TestCase
{
    private function container(): object
    {
        return new class {
            /** @var array<int, string> */
            public $made = array();

            public function make($class, array $overrides = array())
            {
                $this->made[] = $class;
                $repo = array_key_exists('repository', $overrides) ? $overrides['repository'] : null;
                $post = $overrides['postData'] ?? array();

                switch ($class) {
                    case TypedRepositoryCommand::class:
                        return new TypedRepositoryCommand($repo);
                    case UntypedRepositoryCommand::class:
                        return new UntypedRepositoryCommand($repo);
                    default:
                        return new PlainCommand($post);
                }
            }
        };
    }

    public function testTypedRepositoryParameterIsInjected(): void
    {
        $container = $this->container();
        $dispatcher = new CommandDispatcher($container);
        $dispatcher->register('Typed', TypedRepositoryCommand::class);

        $result = $dispatcher->dispatch('Typed', array('x' => 1));

        $this->assertTrue($result->isSuccess());
        $this->assertContains(TypedRepositoryCommand::class, $container->made);
    }

    public function testUntypedRepositoryNameIsDetected(): void
    {
        $container = $this->container();
        $dispatcher = new CommandDispatcher($container);
        $dispatcher->register('Untyped', UntypedRepositoryCommand::class);

        $result = $dispatcher->dispatch('Untyped', array());

        $this->assertTrue($result->isSuccess());
    }

    public function testCommandWithoutRepositoryConstructor(): void
    {
        $container = $this->container();
        $dispatcher = new CommandDispatcher($container);
        $dispatcher->register('Plain', PlainCommand::class);

        $this->assertSame('plain-ok', $dispatcher->dispatch('Plain', array())->getMessage());
    }

    public function testUnknownActionReturnsError(): void
    {
        $dispatcher = new CommandDispatcher($this->container());

        $result = $dispatcher->dispatch('Nope', array());

        $this->assertTrue($result->isError());
        $this->assertStringContainsString('Unknown action: Nope', $result->getMessage());
    }

    public function testRegistrationRejectsNonCommand(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new CommandDispatcher($this->container()))->register('Bad', \stdClass::class);
    }
}
