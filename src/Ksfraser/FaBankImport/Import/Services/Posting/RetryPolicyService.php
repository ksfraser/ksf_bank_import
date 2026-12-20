<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Import\Services\Posting;

use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IRetryPolicy;

/**
 * Default exponential-backoff retry policy for posting failures.
 *
 * Attempts are 1-based: attempt 1 waits 5 seconds, attempt 2 waits 10,
 * attempt 3 waits 20. Anything outside the supported range returns -1,
 * which callers treat as "do not retry".
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
final class RetryPolicyService implements IRetryPolicy
{
    public const BASE_DELAY_SECONDS = 5;
    public const MAX_ATTEMPTS = 3;

    /**
     * @param int $attemptNumber The retry attempt number (1-based)
     * @return int Delay in seconds, or -1 when no retry should occur
     * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
     */
    public function calculateBackoff(int $attemptNumber): int
    {
        if ($attemptNumber < 1 || $attemptNumber > self::MAX_ATTEMPTS) {
            return -1;
        }

        return (int) (self::BASE_DELAY_SECONDS * (2 ** ($attemptNumber - 1)));
    }
}
