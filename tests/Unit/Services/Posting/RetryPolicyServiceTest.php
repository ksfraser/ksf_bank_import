<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Services\Posting;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Import\Services\Posting\RetryPolicyService;

/**
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class RetryPolicyServiceTest extends TestCase
{
    public function testFirstAttemptUsesBaseDelay(): void
    {
        $policy = new RetryPolicyService();

        $this->assertSame(5, $policy->calculateBackoff(1));
    }

    public function testBackoffDoublesForEachAttempt(): void
    {
        $policy = new RetryPolicyService();

        $this->assertSame(10, $policy->calculateBackoff(2));
        $this->assertSame(20, $policy->calculateBackoff(3));
    }

    public function testAttemptBeyondMaximumReturnsNoRetry(): void
    {
        $policy = new RetryPolicyService();

        $this->assertSame(-1, $policy->calculateBackoff(RetryPolicyService::MAX_ATTEMPTS + 1));
    }

    public function testInvalidAttemptNumbersReturnNoRetry(): void
    {
        $policy = new RetryPolicyService();

        $this->assertSame(-1, $policy->calculateBackoff(0));
        $this->assertSame(-1, $policy->calculateBackoff(-1));
    }
}
