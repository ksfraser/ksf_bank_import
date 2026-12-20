<?php

declare(strict_types=1);

namespace Tests\Ksfraser\FaBankImport\Unit\Tools;

require_once __DIR__ . '/../../../includes/bulk_match.inc';

use PHPUnit\Framework\TestCase;

class BulkMatchScoreTest extends TestCase
{
    public function testBothMissingFieldsScoreZero(): void
    {
        $candidate = array('acctid' => '', 'fitid' => '', 'merchant' => '', 'category' => '', 'checknumber' => '', 'transactionTitle' => '', 'memo' => '');
        $master = $candidate;

        $this->assertSame(0, bulk_match_score($candidate, $master));
    }

    public function testMatchingIdentityFieldsScorePoints(): void
    {
        $candidate = array(
            'acctid' => 'ACC-001',
            'fitid' => 'FIT-123',
            'merchant' => 'Merchant X',
            'category' => 'Cat',
            'checknumber' => '100',
            'transactionTitle' => 'Title',
            'memo' => 'Memo',
        );
        $master = $candidate;

        $this->assertSame(100, bulk_match_score($candidate, $master));
    }

    public function testMismatchedIdentityFieldsScoreZero(): void
    {
        $candidate = array(
            'acctid' => 'ACC-001',
            'fitid' => 'FIT-123',
            'merchant' => 'Merchant X',
            'category' => 'Cat',
            'checknumber' => '100',
            'transactionTitle' => 'Title',
            'memo' => 'Memo',
        );
        $master = array(
            'acctid' => 'ACC-002',
            'fitid' => 'FIT-999',
            'merchant' => 'Other',
            'category' => 'Other',
            'checknumber' => '999',
            'transactionTitle' => 'Other',
            'memo' => 'Other',
        );

        $this->assertSame(0, bulk_match_score($candidate, $master));
    }

    public function testNormalizationIsCaseAndSpaceInsensitive(): void
    {
        $candidate = array('acctid' => ' Acc-001 ', 'fitid' => ' fit-123 ');
        $master = array('acctid' => 'ACC-001', 'fitid' => 'FIT-123');

        $this->assertSame(40, bulk_match_score($candidate, $master));
    }
}
