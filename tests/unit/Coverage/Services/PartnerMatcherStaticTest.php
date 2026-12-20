<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Services;

use Ksfraser\FaBankImport\Services\PartnerMatcher;
use PHPUnit\Framework\TestCase;

/**
 * @BABOK FR-VAL-004 | BR-VAL-004 | UAT-VAL-006
 */
final class PartnerMatcherStaticTest extends TestCase
{
    public function testStaticWrappersDelegateToInstanceMethods(): void
    {
        $match = PartnerMatcher::searchByBankAccountStatic('S', '12345');

        $this->assertIsArray($match);
        $this->assertTrue(PartnerMatcher::hasMatchStatic($match));
        $this->assertSame(1, PartnerMatcher::getPartnerIdStatic($match));
        $this->assertSame(1, PartnerMatcher::getPartnerDetailIdStatic($match));
    }

    public function testStaticSearchByEmptyBankAccountReturnsEmpty(): void
    {
        $this->assertSame([], PartnerMatcher::searchByBankAccountStatic('S', ''));
        $this->assertFalse(PartnerMatcher::hasMatchStatic([]));
        $this->assertNull(PartnerMatcher::getPartnerIdStatic([]));
        $this->assertNull(PartnerMatcher::getPartnerDetailIdStatic([]));
    }
}
