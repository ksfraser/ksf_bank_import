<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Services;

require_once __DIR__ . '/Support/ValueKeyword.php';
require_once __DIR__ . '/Support/MatchFixtures.php';

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Domain\ValueObjects\KeywordMatch;
use Ksfraser\FaBankImport\Services\KeywordMatchingService;
use Ksfraser\FaBankImport\Services\TransactionMatchingService;
use Ksfraser\FaBankImport\Tests\Unit\Coverage\Services\Support\MatchFixtures;

class TransactionMatchingServiceTest extends TestCase
{
    use MatchFixtures;

    public function testRejectsTransactionWithoutSearchableFields(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new TransactionMatchingService(new StubKeywordMatchingService()))->matchTransaction(array());
    }

    public function testRejectsCandidatesWithoutSearchableFields(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new TransactionMatchingService(new StubKeywordMatchingService()))
            ->getTransactionCandidates(array());
    }

    public function testBlankSearchTextReturnsEmpty(): void
    {
        $service = new TransactionMatchingService(new StubKeywordMatchingService(array($this->makeKeywordMatch())));

        $this->assertSame(array(), $service->matchTransaction(array('memo' => '   ')));
        $this->assertSame(array(), $service->getTransactionCandidates(array('memo' => '   ')));
    }

    public function testNoMatchesReturnsEmpty(): void
    {
        $service = new TransactionMatchingService(new StubKeywordMatchingService(array()));

        $this->assertSame(array(), $service->matchTransaction(array('memo' => 'ACME')));
        $this->assertSame(array(), $service->getTransactionCandidates(array('memo' => 'ACME')));
    }

    public function testMatchTransactionAppliesContextAndPassesSearchText(): void
    {
        $stub = new StubKeywordMatchingService(array($this->makeKeywordMatch()));
        $service = new TransactionMatchingService($stub);

        $result = $service->matchTransaction(array(
            'account' => '123456',
            'transactionTitle' => 'PAYMENT',
            'memo' => 'ACME',
            'date' => date('Y-m-d'),
            'amount' => 100.0,
            'type' => 'CHECK',
        ), 1);

        $this->assertSame('123456 PAYMENT ACME', $stub->lastSearchText);
        $this->assertSame(1, $stub->lastPartnerType);
        $this->assertSame(5, $stub->lastLimit);
        $this->assertSame(1, $result['partner_id']);
        $this->assertSame(1, $result['partner_type']);
        $this->assertSame(10, $result['partner_detail_id']);
        $this->assertSame('ACME CORP', $result['partner_name']);
        $this->assertSame(80.0, $result['original_confidence']);
        $this->assertTrue($result['context_adjusted']);
        $this->assertSame(91.0, $result['confidence']);
        $this->assertTrue($result['auto_match']);
        $this->assertSame(array('acme'), $result['matched_keywords']);
        $this->assertSame(1, $result['keyword_count']);
        $this->assertSame(100.0, $result['transaction_amount']);
        $this->assertSame('CHECK', $result['transaction_type']);
    }

    public function testMatchTransactionWithZeroBoostStillFlagsAdjusted(): void
    {
        $service = new TransactionMatchingService(new StubKeywordMatchingService(array($this->makeKeywordMatch())));

        $result = $service->matchTransaction(array('memo' => 'ACME'));

        $this->assertTrue($result['context_adjusted']);
        $this->assertSame(80.0, $result['confidence']);
        $this->assertTrue($result['auto_match']);
        $this->assertNull($result['transaction_amount']);
        $this->assertNull($result['transaction_type']);
    }

    public function testMatchTransactionClampsHighAndLowConfidence(): void
    {
        $high = new TransactionMatchingService(new StubKeywordMatchingService(array(
            $this->makeKeywordMatch(1, 1, 10, 'ACME', array('acme'), 10, 10.0, 95.0, 95.0),
        )));
        $result = $high->matchTransaction(array(
            'memo' => 'ACME',
            'date' => date('Y-m-d'),
            'amount' => 100.0,
            'type' => 'CHECK',
        ));
        $this->assertSame(100.0, $result['confidence']);

        $low = new TransactionMatchingService(new StubKeywordMatchingService(array(
            $this->makeKeywordMatch(1, 1, 10, 'ACME', array('acme'), 10, 10.0, 2.0, 2.0),
        )));
        $result = $low->matchTransaction(array(
            'memo' => 'ACME',
            'date' => date('Y-m-d', strtotime('-200 days')),
            'amount' => 1.0,
        ));
        $this->assertSame(0.0, $result['confidence']);
        $this->assertFalse($result['auto_match']);
    }

    public function testRecencyBranches(): void
    {
        $this->assertSame(5.0, $this->matchConfidence(array('memo' => 'ACME', 'date' => date('Y-m-d'))));
        $this->assertSame(3.0, $this->matchConfidence(array('memo' => 'ACME', 'date' => date('Y-m-d', strtotime('-10 days')))));
        $this->assertSame(1.0, $this->matchConfidence(array('memo' => 'ACME', 'date' => date('Y-m-d', strtotime('-40 days')))));
        $this->assertSame(-2.0, $this->matchConfidence(array('memo' => 'ACME', 'date' => date('Y-m-d', strtotime('-200 days')))));
    }

    public function testAmountRangeBranches(): void
    {
        $this->assertSame(-5.0, $this->matchConfidence(array('memo' => 'ACME', 'amount' => 4.99)));
        $this->assertSame(-2.0, $this->matchConfidence(array('memo' => 'ACME', 'amount' => 10.0)));
        $this->assertSame(3.0, $this->matchConfidence(array('memo' => 'ACME', 'amount' => 25.0)));
        $this->assertSame(3.0, $this->matchConfidence(array('memo' => 'ACME', 'amount' => 1000.0)));
        $this->assertSame(2.0, $this->matchConfidence(array('memo' => 'ACME', 'amount' => 1001.0)));
    }

    public function testTypeConsistencyBranches(): void
    {
        $this->assertSame(3.0, $this->matchConfidence(array('memo' => 'ACME', 'type' => 'CHECK'), 1));
        $this->assertSame(3.0, $this->matchConfidence(array('memo' => 'ACME', 'type' => 'bank_transfer'), 1));
        $this->assertSame(0.0, $this->matchConfidence(array('memo' => 'ACME', 'type' => 'INVOICE'), 1));
        $this->assertSame(3.0, $this->matchConfidence(array('memo' => 'ACME', 'type' => 'invoice'), 2));
        $this->assertSame(3.0, $this->matchConfidence(array('memo' => 'ACME', 'type' => 'check_deposit'), 2));
        $this->assertSame(0.0, $this->matchConfidence(array('memo' => 'ACME', 'type' => 'CHECK'), 2));
        $this->assertSame(0.0, $this->matchConfidence(array('memo' => 'ACME', 'type' => 'WIRE'), 3));
    }

    public function testGetTransactionCandidatesReturnsAllMatches(): void
    {
        $service = new TransactionMatchingService(new StubKeywordMatchingService(array(
            $this->makeKeywordMatch(),
            $this->makeKeywordMatch(2, 2, 20, 'BETA', array('beta'), 5, 5.0, 50.0, 50.0),
        )));

        $candidates = $service->getTransactionCandidates(array(
            'transactionTitle' => 'PAYMENT',
            'date' => date('Y-m-d'),
            'amount' => 1000.0,
            'type' => 'CHECK',
        ), 1, 3);

        $this->assertCount(2, $candidates);
        $this->assertSame(1, $candidates[0]['partner_id']);
        $this->assertSame(91.0, $candidates[0]['confidence']);
        $this->assertSame(11.0, $candidates[0]['context_boost']);
        $this->assertTrue($candidates[0]['context_adjusted']);
        $this->assertSame(array('acme'), $candidates[0]['matched_keywords']);
        $this->assertSame(2, $candidates[1]['partner_id']);
        $this->assertSame(58.0, $candidates[1]['confidence']);
        $this->assertSame(8.0, $candidates[1]['context_boost']);
        $this->assertSame(1, $candidates[1]['keyword_count']);
    }

    public function testBuildSearchTextUsesEachAvailableField(): void
    {
        $stub = new StubKeywordMatchingService(array());
        $service = new TransactionMatchingService($stub);

        $service->matchTransaction(array('account' => 'ACC'));
        $this->assertSame('ACC', $stub->lastSearchText);

        $service->matchTransaction(array('transactionTitle' => 'TITLE'));
        $this->assertSame('TITLE', $stub->lastSearchText);

        $service->matchTransaction(array('memo' => 'MEMO'));
        $this->assertSame('MEMO', $stub->lastSearchText);
    }

    private function matchConfidence(array $transaction, int $partnerType = 1): float
    {
        $service = new TransactionMatchingService(new StubKeywordMatchingService(array(
            $this->makeKeywordMatch(1, $partnerType, 10, 'ACME', array('acme'), 10, 10.0, 80.0, 80.0),
        )));

        $result = $service->matchTransaction($transaction);

        return $result['confidence'] - 80.0;
    }
}

class StubKeywordMatchingService extends KeywordMatchingService
{
    private $matches;
    public $lastSearchText;
    public $lastPartnerType;
    public $lastLimit;

    public function __construct(array $matches = array())
    {
        $this->matches = $matches;
    }

    public function search(string $searchText, ?int $partnerType = null, ?int $limit = null): array
    {
        $this->lastSearchText = $searchText;
        $this->lastPartnerType = $partnerType;
        $this->lastLimit = $limit;

        return $this->matches;
    }
}
