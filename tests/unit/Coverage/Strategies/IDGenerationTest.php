<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Strategies;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Services\ReferenceNumberService;
use Ksfraser\FaBankImport\Strategies\IDGeneration\BankAccountIdentifierStrategy;
use Ksfraser\FaBankImport\Strategies\IDGeneration\ConfigKeyGenerationStrategy;
use Ksfraser\FaBankImport\Strategies\IDGeneration\IDGenerationContext;
use Ksfraser\FaBankImport\Strategies\IDGeneration\IDGenerationStrategy;
use Ksfraser\FaBankImport\Strategies\IDGeneration\TransactionReferenceStrategy;

class IDGenerationTest extends TestCase
{
    public function testBankAccountIdentifierStrategy(): void
    {
        $strategy = new BankAccountIdentifierStrategy();
        $this->assertSame('bank_account_identifier', $strategy->getStrategyName());
        $this->assertSame('1|2|intu:3', $strategy->generate(array('bankid' => '1', 'acctid' => '2', 'intu_bid' => '3')));
        $this->assertSame('1', $strategy->generate(array('bankid' => '1')));
        $this->assertTrue($strategy->validateParameters(array('acctid' => 'x')));
        $this->assertFalse($strategy->validateParameters(array()));
        $this->assertArrayHasKey('bankid', $strategy->getRequiredParameters());

        $this->expectException(InvalidArgumentException::class);
        $strategy->generate(array());
    }

    public function testConfigKeyStrategy(): void
    {
        $strategy = new ConfigKeyGenerationStrategy();
        $this->assertSame('config_key_generation', $strategy->getStrategyName());
        $key = $strategy->generate(array('account_identifier' => 'Checking 1234'));
        $this->assertStringStartsWith('acct_assoc.Checking1234.', $key);
        $this->assertLessThanOrEqual(100, strlen($key));

        $long = $strategy->generate(array('account_identifier' => str_repeat('a', 200)));
        $this->assertLessThanOrEqual(100, strlen($long));

        $blank = $strategy->generate(array('account_identifier' => '   '));
        $this->assertStringStartsWith('acct_assoc.acct.', $blank);

        $this->assertTrue($strategy->validateParameters(array('account_identifier' => 'x')));
        $this->assertFalse($strategy->validateParameters(array()));
        $this->assertArrayHasKey('account_identifier', $strategy->getRequiredParameters());

        $this->expectException(InvalidArgumentException::class);
        $strategy->generate(array());
    }

    public function testTransactionReferenceStrategy(): void
    {
        $service = new class extends ReferenceNumberService {
            public function getUniqueReference(int $transType): string
            {
                return 'REF-' . $transType;
            }
        };
        $strategy = new TransactionReferenceStrategy($service);
        $this->assertSame('transaction_reference', $strategy->getStrategyName());
        $this->assertSame('REF-2', $strategy->generate(array('trans_type' => 2)));
        $this->assertTrue($strategy->validateParameters(array('trans_type' => 2)));
        $this->assertFalse($strategy->validateParameters(array('trans_type' => '2')));
        $this->assertFalse($strategy->validateParameters(array('trans_type' => 0)));
        $this->assertArrayHasKey('trans_type', $strategy->getRequiredParameters());

        $this->expectException(InvalidArgumentException::class);
        $strategy->generate(array());
    }

    public function testContext(): void
    {
        $context = new IDGenerationContext();
        $this->assertCount(3, $context->getStrategies());
        $this->assertTrue($context->hasStrategy('bank_account_identifier'));
        $this->assertFalse($context->hasStrategy('nope'));
        $this->assertSame('1|2', $context->generate('bank_account_identifier', array('bankid' => 1, 'acctid' => 2)));
        $this->assertArrayHasKey('config_key_generation', $context->getStrategyInfo());

        $custom = new class implements IDGenerationStrategy {
            public function getStrategyName(): string { return 'custom'; }
            public function generate(array $parameters): string { return 'x'; }
            public function validateParameters(array $parameters): bool { return true; }
            public function getRequiredParameters(): array { return array('a' => 'b'); }
        };
        $this->assertSame($context, $context->registerStrategy($custom));
        $this->assertSame('x', $context->generate('custom', array()));

        $this->expectException(InvalidArgumentException::class);
        $context->generate('missing', array());
    }

    public function testContextRejectsInvalidParameters(): void
    {
        $context = new IDGenerationContext();
        $this->expectException(InvalidArgumentException::class);
        $context->generate('config_key_generation', array());
    }
}
