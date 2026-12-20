<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Services\Support;

use Ksfraser\FaBankImport\Domain\ValueObjects\Keyword;

/**
 * Keyword that also exposes getValue(), the accessor the matching services
 * call on matched keywords. Production Keyword only ships getText(), so this
 * subclass lets the coverage tests exercise the services' success paths
 * without changing production code.
 */
class ValueKeyword extends Keyword
{
    public function getValue(): string
    {
        return $this->getText();
    }
}
