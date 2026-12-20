<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\FaBankImport\Exceptions;

use Ksfraser\FaBankImport\Exceptions\InvalidAmountException;
use Ksfraser\FaBankImport\Exceptions\InvalidDateException;
use Ksfraser\FaBankImport\Exceptions\InvalidTransactionTypeException;
use Ksfraser\FaBankImport\Exceptions\TransactionValidationException;
use PHPUnit\Framework\TestCase;

final class TransactionValidationExceptionTest extends TestCase
{
    public function testItBuildsTheMessageFromTheValidationErrors(): void
    {
        $exception = new TransactionValidationException(['Invalid transaction type']);

        $this->assertInstanceOf(\Exception::class, $exception);
        $this->assertSame('Transaction validation failed: Invalid transaction type', $exception->getMessage());
        $this->assertSame(0, $exception->getCode());
        $this->assertSame(['Invalid transaction type'], $exception->getValidationErrors());
    }

    public function testItJoinsSeveralValidationErrors(): void
    {
        $exception = new TransactionValidationException(['first problem', 'second problem']);

        $this->assertSame(
            'Transaction validation failed: first problem, second problem',
            $exception->getMessage()
        );
        $this->assertSame(['first problem', 'second problem'], $exception->getValidationErrors());
    }

    public function testAnExplicitMessageWins(): void
    {
        $exception = new TransactionValidationException(['ignored'], 'Custom message', 42);

        $this->assertSame('Custom message', $exception->getMessage());
        $this->assertSame(42, $exception->getCode());
        $this->assertSame(['ignored'], $exception->getValidationErrors());
    }

    public function testInvalidTransactionTypeExceptionHasStableCode(): void
    {
        $exception = new InvalidTransactionTypeException();

        $this->assertInstanceOf(TransactionValidationException::class, $exception);
        $this->assertSame('Transaction validation failed: Invalid transaction type', $exception->getMessage());
        $this->assertSame(1001, $exception->getCode());
        $this->assertSame(['Invalid transaction type'], $exception->getValidationErrors());
    }

    public function testInvalidAmountExceptionHasStableCode(): void
    {
        $exception = new InvalidAmountException('Amount exceeds limit');

        $this->assertInstanceOf(TransactionValidationException::class, $exception);
        $this->assertSame('Transaction validation failed: Amount exceeds limit', $exception->getMessage());
        $this->assertSame(1002, $exception->getCode());
        $this->assertSame(['Amount exceeds limit'], $exception->getValidationErrors());
    }

    public function testInvalidDateExceptionHasStableCode(): void
    {
        $exception = new InvalidDateException('Bad date format');

        $this->assertInstanceOf(TransactionValidationException::class, $exception);
        $this->assertSame('Transaction validation failed: Bad date format', $exception->getMessage());
        $this->assertSame(1003, $exception->getCode());
        $this->assertSame(['Bad date format'], $exception->getValidationErrors());
    }
}
