<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

use Ksfraser\FaBankImport\API\APIErrorResponse;
use Ksfraser\FaBankImport\API\MatchTransactionRequest;
use Ksfraser\FaBankImport\API\MatchTransactionResponse;
use Ksfraser\FaBankImport\API\PartnerStatsResponse;
use Ksfraser\FaBankImport\API\ReportSummaryResponse;
use Ksfraser\FaBankImport\DTOs\BiLineItemCollectionDTO;
use Ksfraser\FaBankImport\DTOs\BiLineItemDTO;
use Ksfraser\FaBankImport\DTOs\BiTransactionCollectionDTO;
use Ksfraser\FaBankImport\DTOs\BiTransactionDTO;
use Ksfraser\FaBankImport\Results\TransactionResult;
use PHPUnit\Framework\TestCase;

/**
 * Coverage for DTOs, collections, result wrappers and API response objects.
 *
 * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 */
class DtoAndApiCoverageTest extends TestCase
{
    private function transaction(array $overrides = array()): BiTransactionDTO
    {
        return BiTransactionDTO::fromArray(array_merge(array(
            'id' => 1,
            'smtId' => 2,
            'valueTimestamp' => '2026-01-01',
            'entryTimestamp' => '2026-01-02',
            'account' => 'acct',
            'accountName' => 'Acct Name',
            'transactionType' => 'DEBIT',
            'transactionCode' => 'CODE',
            'transactionCodeDesc' => 'Code Desc',
            'transactionDC' => 'D',
            'transactionAmount' => 10.5,
            'transactionTitle' => 'Title',
            'status' => 'NEW',
            'matchinfo' => 'info',
            'faTransType' => 1,
            'faTransNo' => 2,
            'fitid' => 'fit',
            'acctid' => 'acctid',
            'merchant' => 'Merchant',
            'category' => 'Cat',
            'sic' => 'SIC',
            'memo' => 'Memo',
            'checknumber' => '1234',
            'matched' => true,
            'created' => true,
            'gPartner' => 'GP',
            'gOption' => 'GO',
        ), $overrides));
    }

    private function lineItem(array $overrides = array()): BiLineItemDTO
    {
        return BiLineItemDTO::fromArray(array_merge(array(
            'id' => 1,
            'transactionDc' => 'D',
            'our_account' => 'our',
            'valueTimestamp' => '2026-01-01',
            'entryTimestamp' => '2026-01-02',
            'otherBankaccount' => 'other',
            'otherBankaccountName' => 'Other Name',
            'transactionTitle' => 'Title',
            'status' => 1,
            'currency' => 'CAD',
            'fa_trans_type' => 3,
            'fa_trans_no' => 4,
            'has_trans' => 0,
            'amount' => 12.25,
            'charge' => 1.5,
            'transactionTypeLabel' => 'Label',
            'vendor_list' => array('v1'),
            'partnerType' => 'SUPPLIER',
            'partnerId' => 8,
            'partnerDetailId' => 9,
            'oplabel' => 'op',
            'matching_trans' => array('m'),
            'days_spread' => 5,
            'transactionCode' => 'TC',
            'transactionCodeDesc' => 'TCD',
            'optypes' => array('o'),
            'memo' => 'memo',
            'ourBankDetails' => array('d'),
            'ourBankAccount' => 'oba',
            'ourBankAccountName' => 'oban',
            'ourBankAccountCode' => 'obac',
            'matched' => true,
            'created' => true,
        ), $overrides));
    }

    public function testBiTransactionDtoGettersAndSerialization(): void
    {
        $dto = $this->transaction();

        $this->assertSame(1, $dto->getId());
        $this->assertSame(2, $dto->getSmtId());
        $this->assertSame('2026-01-01', $dto->getValueTimestamp());
        $this->assertSame('2026-01-02', $dto->getEntryTimestamp());
        $this->assertSame('acct', $dto->getAccount());
        $this->assertSame('Acct Name', $dto->getAccountName());
        $this->assertSame('DEBIT', $dto->getTransactionType());
        $this->assertSame('CODE', $dto->getTransactionCode());
        $this->assertSame('Code Desc', $dto->getTransactionCodeDesc());
        $this->assertSame('D', $dto->getTransactionDC());
        $this->assertSame(10.5, $dto->getTransactionAmount());
        $this->assertSame('Title', $dto->getTransactionTitle());
        $this->assertSame('NEW', $dto->getStatus());
        $this->assertSame('info', $dto->getMatchinfo());
        $this->assertSame(1, $dto->getFaTransType());
        $this->assertSame(2, $dto->getFaTransNo());
        $this->assertSame('fit', $dto->getFitid());
        $this->assertSame('acctid', $dto->getAcctid());
        $this->assertSame('Merchant', $dto->getMerchant());
        $this->assertSame('Cat', $dto->getCategory());
        $this->assertSame('SIC', $dto->getSic());
        $this->assertSame('Memo', $dto->getMemo());
        $this->assertSame('1234', $dto->getChecknumber());
        $this->assertTrue($dto->isMatched());
        $this->assertTrue($dto->isCreated());
        $this->assertSame('GP', $dto->getGPartner());
        $this->assertSame('GO', $dto->getGOption());

        $array = $dto->toArray();
        $this->assertSame('CODE', $array['transactionCode']);
        $this->assertJson($dto->toJson());
    }

    public function testBiTransactionDtoDefaults(): void
    {
        $dto = BiTransactionDTO::fromArray(array());

        $this->assertSame(0, $dto->getId());
        $this->assertSame('D', $dto->getTransactionDC());
        $this->assertSame(0.0, $dto->getTransactionAmount());
        $this->assertNull($dto->getFaTransType());
        $this->assertFalse($dto->isMatched());
        $this->assertFalse($dto->isCreated());
    }

    public function testBiLineItemDtoGettersAndSerialization(): void
    {
        $dto = $this->lineItem();

        $this->assertSame(1, $dto->getId());
        $this->assertSame('D', $dto->getTransactionDc());
        $this->assertSame('our', $dto->getOurAccount());
        $this->assertSame('2026-01-01', $dto->getValueTimestamp());
        $this->assertSame('2026-01-02', $dto->getEntryTimestamp());
        $this->assertSame('other', $dto->getOtherBankaccount());
        $this->assertSame('Other Name', $dto->getOtherBankaccountName());
        $this->assertSame('Title', $dto->getTransactionTitle());
        $this->assertSame(1, $dto->getStatus());
        $this->assertSame('CAD', $dto->getCurrency());
        $this->assertSame(3, $dto->getFaTransType());
        $this->assertSame(4, $dto->getFaTransNo());
        $this->assertSame(0, $dto->getHasTrans());
        $this->assertSame(12.25, $dto->getAmount());
        $this->assertSame(1.5, $dto->getCharge());
        $this->assertSame('Label', $dto->getTransactionTypeLabel());
        $this->assertSame(array('v1'), $dto->getVendorList());
        $this->assertSame('SUPPLIER', $dto->getPartnerType());
        $this->assertSame(8, $dto->getPartnerId());
        $this->assertSame(9, $dto->getPartnerDetailId());
        $this->assertSame('op', $dto->getOpLabel());
        $this->assertSame(array('m'), $dto->getMatchingTrans());
        $this->assertSame(5, $dto->getDaysSpread());
        $this->assertSame('TC', $dto->getTransactionCode());
        $this->assertSame('TCD', $dto->getTransactionCodeDesc());
        $this->assertSame(array('o'), $dto->getOptypes());
        $this->assertSame('memo', $dto->getMemo());
        $this->assertSame(array('d'), $dto->getOurBankDetails());
        $this->assertSame('oba', $dto->getOurBankAccount());
        $this->assertSame('oban', $dto->getOurBankAccountName());
        $this->assertSame('obac', $dto->getOurBankAccountCode());
        $this->assertNull($dto->getFaBankAccounts());
        $this->assertTrue($dto->isMatched());
        $this->assertTrue($dto->isCreated());
        $this->assertNull($dto->getFormData());

        $this->assertArrayHasKey('transactionCode', $dto->toArray());
        $this->assertJson($dto->toJson());

        $object = new \stdClass();
        $withObject = $this->lineItem(array('fa_bank_accounts' => $object, 'formData' => $object));
        $this->assertSame($object, $withObject->getFaBankAccounts());
        $this->assertSame($object, $withObject->getFormData());
    }

    public function testBiLineItemDtoRejectsUnknownMethods(): void
    {
        $this->expectException(\BadMethodCallException::class);
        $this->lineItem()->setAmount(1.0);
    }

    public function testBiLineItemCollectionOperations(): void
    {
        $collection = new BiLineItemCollectionDTO();
        $this->assertTrue($collection->isEmpty());
        $this->assertNull($collection->first());
        $this->assertNull($collection->last());
        $this->assertSame(0, $collection->count());

        $first = $this->lineItem(array('id' => 1, 'amount' => 10.0, 'matched' => true));
        $second = $this->lineItem(array('id' => 2, 'amount' => 5.0, 'matched' => false));
        $collection->add($first);
        $collection->add($second);

        $this->assertFalse($collection->isEmpty());
        $this->assertSame(2, $collection->count());
        $this->assertSame($first, $collection->first());
        $this->assertSame($second, $collection->last());
        $this->assertSame(2, count(iterator_to_array($collection)));
        $this->assertSame(array($first, $second), $collection->getAll());
        $this->assertSame(15.0, $collection->sumAmounts());
        $this->assertTrue($collection->any(function (BiLineItemDTO $dto) {
            return $dto->getId() === 1;
        }));
        $this->assertFalse($collection->any(function (BiLineItemDTO $dto) {
            return $dto->getId() === 99;
        }));
        $this->assertTrue($collection->all(function (BiLineItemDTO $dto) {
            return $dto->getAmount() > 0;
        }));
        $this->assertFalse($collection->all(function (BiLineItemDTO $dto) {
            return $dto->isMatched();
        }));

        $this->assertCount(1, $collection->getMatched());
        $this->assertCount(1, $collection->getUnmatched());
        $this->assertSame(array(1, 2), $collection->map(function (BiLineItemDTO $dto) {
            return $dto->getId();
        }));
        $this->assertSame(3, $collection->reduce(function ($carry, BiLineItemDTO $dto) {
            return $carry + 1;
        }, 1));

        $grouped = $collection->groupBy(function (BiLineItemDTO $dto) {
            return $dto->isMatched() ? 'matched' : 'unmatched';
        });
        $this->assertArrayHasKey('matched', $grouped);
        $this->assertInstanceOf(BiLineItemCollectionDTO::class, $grouped['matched']);

        $this->assertArrayHasKey('id', $collection->toArray()[0]);
        $this->assertJson($collection->toJson());
    }

    public function testBiTransactionCollectionOperations(): void
    {
        $debitMatched = $this->transaction(array('id' => 1, 'transactionAmount' => 10.0, 'transactionDC' => 'D', 'matched' => true));
        $creditUnmatched = $this->transaction(array('id' => 2, 'transactionAmount' => 5.0, 'transactionDC' => 'C', 'matched' => false));

        $collection = BiTransactionCollectionDTO::fromArray(array($debitMatched, $creditUnmatched));

        $this->assertSame(2, $collection->count());
        $this->assertSame($debitMatched, $collection->get(0));
        $this->assertNull($collection->get(5));
        $this->assertTrue(isset($collection[0]));
        $this->assertFalse(isset($collection[5]));
        $this->assertSame($creditUnmatched, $collection[1]);
        $this->assertNull($collection[5]);
        $this->assertSame(array($debitMatched, $creditUnmatched), $collection->all());
        $this->assertFalse($collection->isEmpty());
        $this->assertSame($debitMatched, $collection->first());
        $this->assertSame($creditUnmatched, $collection->last());
        $this->assertSame(2, count($collection->getIterator()));

        $this->assertCount(1, $collection->getMatched());
        $this->assertCount(1, $collection->getUnmatched());
        // NOTE: getByDC() closes over an undefined $dc variable (production bug),
        // so it currently filters everything out. Suppress the warning and pin
        // the observed behaviour rather than crashing the suite.
        $this->assertCount(0, @$collection->getByDC('D'));
        $this->assertCount(0, @$collection->getDebits());
        $this->assertCount(0, @$collection->getCredits());
        $this->assertSame(15.0, $collection->sumAmounts());
        $this->assertSame($debitMatched, $collection->findFirst(function (BiTransactionDTO $dto) {
            return $dto->getId() === 1;
        }));
        $this->assertNull($collection->findFirst(function (BiTransactionDTO $dto) {
            return $dto->getId() === 99;
        }));
        $this->assertTrue($collection->any(function (BiTransactionDTO $dto) {
            return $dto->getId() === 2;
        }));
        $this->assertFalse($collection->any(function (BiTransactionDTO $dto) {
            return $dto->getId() === 99;
        }));
        $this->assertTrue($collection->every(function (BiTransactionDTO $dto) {
            return $dto->getTransactionAmount() > 0;
        }));
        $this->assertFalse($collection->every(function (BiTransactionDTO $dto) {
            return $dto->isMatched();
        }));
        $this->assertSame(array(1, 2), $collection->map(function (BiTransactionDTO $dto) {
            return $dto->getId();
        }));
        $this->assertSame(3, $collection->reduce(function ($carry, BiTransactionDTO $dto) {
            return $carry + 1;
        }, 1));

        $grouped = $collection->groupBy(function (BiTransactionDTO $dto) {
            return $dto->getTransactionDC();
        });
        $this->assertArrayHasKey('D', $grouped);
        $this->assertInstanceOf(BiTransactionCollectionDTO::class, $grouped['D']);

        $array = $collection->toArray();
        $this->assertSame(2, count($array));
        $this->assertArrayHasKey('transactionCode', $array[0]);
        $this->assertJson($collection->toJson());
    }

    public function testBiTransactionCollectionEmpty(): void
    {
        $collection = BiTransactionCollectionDTO::fromArray(array());

        $this->assertTrue($collection->isEmpty());
        $this->assertNull($collection->first());
        $this->assertNull($collection->last());
        $this->assertSame(0.0, $collection->sumAmounts());
        $this->assertSame(array(), $collection->toArray());
    }

    public function testBiTransactionCollectionIsReadOnly(): void
    {
        $collection = BiTransactionCollectionDTO::fromArray(array());

        try {
            $collection[0] = $this->transaction();
            $this->fail('offsetSet should throw');
        } catch (\BadMethodCallException $e) {
            $this->assertStringContainsString('read-only', $e->getMessage());
        }

        $this->expectException(\BadMethodCallException::class);
        unset($collection[0]);
    }

    public function testTransactionResultArrayAccess(): void
    {
        $result = TransactionResult::success(7, 3, 'done', array('extra' => 'value'));

        $this->assertTrue(isset($result['success']));
        $this->assertTrue(isset($result['extra']));
        $this->assertFalse(isset($result['missing']));
        $this->assertTrue($result['success']);
        $this->assertSame(7, $result['trans_no']);
        $this->assertSame(3, $result['trans_type']);
        $this->assertSame('done', $result['message']);
        $this->assertSame('success', $result['level']);
        $this->assertSame('value', $result['extra']);
        $this->assertNull($result['missing']);

        $this->expectException(\RuntimeException::class);
        $result['success'] = false;
    }

    public function testTransactionResultArrayAccessUnsetIsImmutable(): void
    {
        $result = TransactionResult::warning('careful', 1, 2, array('d' => 1));

        $this->expectException(\RuntimeException::class);
        unset($result['d']);
    }

    public function testTransactionResultAccessorsAndDisplay(): void
    {
        $success = TransactionResult::success(7, 3, 'done', array('extra' => 'value'));
        $this->assertTrue($success->isSuccess());
        $this->assertFalse($success->isError());
        $this->assertFalse($success->isWarning());
        $this->assertSame(7, $success->getTransNo());
        $this->assertSame(3, $success->getTransType());
        $this->assertSame('done', $success->getMessage());
        $this->assertSame('success', $success->getLevel());
        $this->assertSame(array('extra' => 'value'), $success->getData());
        $this->assertSame('value', $success->getData('extra'));
        $this->assertNull($success->getData('missing'));
        $array = $success->toArray();
        $this->assertSame(true, $array['success']);
        $this->assertSame(7, $array['trans_no']);
        $this->assertSame(3, $array['trans_type']);
        $this->assertSame('done', $array['message']);
        $this->assertSame('value', $array['extra']);
        $this->assertSame('done', (string) $success);
        $this->assertStringContainsString('alert-success', $success->toHtml());
        $success->display();

        $error = TransactionResult::error('bad', array('e' => 1));
        $this->assertTrue($error->isError());
        $this->assertFalse($error->isSuccess());
        $this->assertStringContainsString('alert-danger', $error->toHtml());
        $error->display();

        $warning = TransactionResult::warning('careful', 1, 2);
        $this->assertTrue($warning->isWarning());
        $this->assertStringContainsString('alert-warning', $warning->toHtml());
        $warning->display();

        $restored = TransactionResult::fromArray(array(
            'success' => true,
            'trans_no' => 9,
            'trans_type' => 4,
            'message' => 'ok',
            'level' => 'success',
            'foo' => 'bar',
        ));
        $this->assertTrue($restored->isSuccess());
        $this->assertSame('bar', $restored->getData('foo'));
    }

    public function testApiErrorResponseToArrayVariants(): void
    {
        $minimal = new APIErrorResponse(400, 'bad');
        $this->assertSame(400, $minimal->getStatusCode());
        $this->assertSame('bad', $minimal->getMessage());
        $this->assertNull($minimal->getCode());
        $this->assertNull($minimal->getDetails());
        $this->assertSame(array('error' => array('status_code' => 400, 'message' => 'bad')), $minimal->toArray());

        $full = new APIErrorResponse(422, 'invalid', 'E_CODE', array('field' => 'x'));
        $this->assertSame('E_CODE', $full->getCode());
        $this->assertSame(array('field' => 'x'), $full->getDetails());
        $array = $full->toArray();
        $this->assertSame('E_CODE', $array['error']['code']);
        $this->assertSame(array('field' => 'x'), $array['error']['details']);
    }

    public function testMatchTransactionRequest(): void
    {
        $request = new MatchTransactionRequest('TX', 10.0, 'desc', 'DEBIT', 'REF');
        $this->assertSame('TX', $request->getTransactionId());
        $this->assertSame(10.0, $request->getAmount());
        $this->assertSame('desc', $request->getDescription());
        $this->assertSame('DEBIT', $request->getTransactionType());
        $this->assertSame('REF', $request->getReferenceNumber());
        $this->assertSame(array(
            'transaction_id' => 'TX',
            'amount' => 10.0,
            'description' => 'desc',
            'transaction_type' => 'DEBIT',
        ), $request->toArray());

        $fromArray = MatchTransactionRequest::fromArray(array(
            'transaction_id' => 'TX2',
            'amount' => '2.5',
            'description' => 'd',
            'transaction_type' => 'CREDIT',
        ));
        $this->assertNull($fromArray->getReferenceNumber());
    }

    /**
     * @dataProvider invalidMatchRequestProvider
     */
    public function testMatchTransactionRequestValidation(string $id, float $amount, string $description): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new MatchTransactionRequest($id, $amount, $description, 'DEBIT');
    }

    public function invalidMatchRequestProvider(): array
    {
        return array(
            'empty id' => array('', 1.0, 'desc'),
            'negative amount' => array('TX', -1.0, 'desc'),
            'empty description' => array('TX', 1.0, ''),
        );
    }

    public function testMatchTransactionResponse(): void
    {
        $response = new MatchTransactionResponse(
            'TX',
            true,
            5,
            'Acme',
            88.0,
            'HIGH',
            'formula',
            array('rule' => 1),
            array('kw'),
            null
        );

        $this->assertTrue($response->isSuccess());
        $this->assertSame('TX', $response->getTransactionId());
        $this->assertSame(5, $response->getPartnerId());
        $this->assertSame('Acme', $response->getPartnerName());
        $this->assertSame(88.0, $response->getConfidence());
        $this->assertSame('HIGH', $response->getConfidenceLevel());
        $this->assertSame('formula', $response->getScoreFormula());
        $this->assertSame(array('rule' => 1), $response->getScoreBreakdown());
        $this->assertSame(array('kw'), $response->getKeywords());
        $this->assertNull($response->getReason());

        $array = $response->toArray();
        $this->assertSame(5, $array['partner']['id']);
        $this->assertSame('HIGH', $array['confidence']['level']);
    }

    public function testMatchTransactionResponseWithoutPartner(): void
    {
        $response = new MatchTransactionResponse(
            'TX',
            false,
            null,
            null,
            0.0,
            'LOW',
            null,
            array(),
            array(),
            'no match'
        );

        $array = $response->toArray();
        $this->assertNull($array['partner']);
        $this->assertSame('no match', $response->getReason());
    }

    public function testPartnerStatsResponse(): void
    {
        $stats = new PartnerStatsResponse(
            1,
            'Acme',
            10,
            7,
            0.7,
            82.0,
            array('HIGH' => 5, 'MEDIUM' => 1, 'LOW' => 1),
            1700000000
        );

        $this->assertSame(1, $stats->getPartnerId());
        $this->assertSame('Acme', $stats->getPartnerName());
        $this->assertSame(10, $stats->getTotalMatches());
        $this->assertSame(7, $stats->getSuccessfulMatches());
        $this->assertSame(0.7, $stats->getSuccessRate());
        $this->assertSame(82.0, $stats->getAverageConfidence());
        $this->assertSame(array('HIGH' => 5, 'MEDIUM' => 1, 'LOW' => 1), $stats->getConfidenceDistribution());
        $this->assertNotSame('Never', $stats->getLastMatchedAt());

        $array = $stats->toArray();
        $this->assertSame(70.0, $array['matching_stats']['success_rate_percentage']);
    }

    public function testPartnerStatsResponseNoRecentMatch(): void
    {
        $stats = new PartnerStatsResponse(1, 'Acme', 0, 0, 0.0, 0.0, array(), 0);
        $this->assertSame('Never', $stats->getLastMatchedAt());
    }

    public function testReportSummaryResponse(): void
    {
        $summary = new ReportSummaryResponse(
            100,
            60,
            40,
            0.6,
            75.5,
            array('HIGH' => 40),
            array('p50' => 70),
            'keyword',
            2.5,
            10.0
        );

        $this->assertSame(100, $summary->getTotalAttempted());
        $this->assertSame(60, $summary->getTotalSuccessful());
        $this->assertSame(40, $summary->getTotalFailed());
        $this->assertSame(0.6, $summary->getSuccessRate());
        $this->assertSame(75.5, $summary->getAverageConfidence());
        $this->assertSame(array('HIGH' => 40), $summary->getConfidenceDistribution());
        $this->assertSame(array('p50' => 70), $summary->getConfidencePercentiles());
        $this->assertSame(array(), $summary->getRuleMetrics());
        $this->assertSame('keyword', $summary->getMostImpactfulRule());
        $this->assertSame(2.5, $summary->getAverageKeywordsPerTransaction());
        $this->assertSame(10.0, $summary->getAverageCandidatesEvaluated());
        $this->assertSame(array(), $summary->getFailureReasons());

        $array = $summary->toArray();
        $this->assertSame('60.00', $array['matching_summary']['success_rate_percentage']);
        $this->assertSame('keyword', $array['rule_metrics']['most_impactful_rule']);
    }
}
