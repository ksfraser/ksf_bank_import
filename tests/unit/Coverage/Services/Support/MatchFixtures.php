<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Services\Support;

use Ksfraser\FaBankImport\Domain\ValueObjects\KeywordMatch;
use Ksfraser\FaBankImport\Domain\ValueObjects\MatchConfidence;
use Ksfraser\FaBankImport\Services\Scoring\SupplierCandidate;
use Ksfraser\FaBankImport\Services\VendorCandidate;

/**
 * Shared builders for the Services coverage tests.
 */
trait MatchFixtures
{
    /**
     * @param array<int,string> $keywords
     */
    protected function makeKeywordMatch(
        int $partnerId = 1,
        int $partnerType = 1,
        int $partnerDetailId = 10,
        string $partnerName = 'ACME CORP',
        array $keywords = array('acme'),
        int $rawScore = 10,
        float $finalScore = 10.0,
        float $coverage = 80.0,
        float $strength = 80.0
    ): KeywordMatch {
        $objects = array();
        foreach ($keywords as $keyword) {
            $objects[] = new ValueKeyword($keyword);
        }

        return new CoverageKeywordMatch(
            $partnerId,
            $partnerType,
            $partnerDetailId,
            $partnerName,
            $objects,
            $rawScore,
            $finalScore,
            new MatchConfidence($coverage, $strength)
        );
    }

    protected function makeCandidate(
        int $partnerId = 1,
        string $partnerName = 'ACME CORP',
        string $partnerAccount = '123456',
        int $partnerType = 1
    ): VendorCandidate {
        return new VendorCandidate($partnerId, $partnerName, $partnerAccount, $partnerType);
    }
}

/**
 * KeywordMatch with the SupplierCandidate marker the scoring engine requires.
 */
class CoverageKeywordMatch extends KeywordMatch implements SupplierCandidate
{
}
