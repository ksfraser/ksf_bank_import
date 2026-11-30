<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

require_once __DIR__ . '/Support/OperationResultStub.php';

use DateTime;
use DateTimeImmutable;
use Ksfraser\Exceptions\Domain\InvalidRepositoryStateException;
use Ksfraser\FaBankImport\Entity\PartnerEntity;
use Ksfraser\FaBankImport\Entity\PartnerMatchResult;
use Ksfraser\FaBankImport\Entity\PartnerType;
use Ksfraser\FaBankImport\Exception\PartnerNotFoundException;
use Ksfraser\FaBankImport\Exception\PartnerPersistenceException;
use Ksfraser\FaBankImport\Exception\PartnerValidationException;
use Ksfraser\FaBankImport\Exception\TrainingException;
use Ksfraser\FaBankImport\Import\Events\DuplicateDecisionMade;
use Ksfraser\FaBankImport\Import\Exceptions\InvalidReasonException;
use Ksfraser\FaBankImport\Import\Results\ValidationResult;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\PostingResultDTO;
use Ksfraser\FaBankImport\Import\Services\Review\DTOs\DuplicateReviewDisplay;
use Ksfraser\FaBankImport\Import\Services\Review\ReviewDecision;
use Ksfraser\FaBankImport\OperationTypes\OperationTypesRegistry;
use Ksfraser\FaBankImport\Results\PaginatedTransactionResult;
use Ksfraser\FaBankImport\Shared\Entities\BankAccountMapping;
use Ksfraser\FaBankImport\Shared\Entities\DuplicateTransaction;
use Ksfraser\FaBankImport\Support\ExceptionDisplayNotifier;
use PHPUnit\Framework\TestCase;

/**
 * Coverage for small value objects, DTOs, results and exception factories.
 *
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 */
class EntityValueObjectCoverageTest extends TestCase
{
    private function sampleDuplicateRow(): array
    {
        return array(
            'duplicate_id' => 7,
            'transaction_code' => 'TX-1',
            'trans_date' => '2026-01-02',
            'amount' => 12.5,
            'counterparty_name' => 'Acme',
            'bank_account_id' => 3,
            'description' => 'desc',
            'reference_number' => 'ref',
            'partner_type' => 'SUPPLIER',
            'bank_code' => 'BK',
            'matched_to_code' => 'MT-1',
            'confidence_score' => 91.5,
            'match_type' => 'EXACT_MATCH',
            'decision_status' => DuplicateTransaction::STATUS_PENDING,
            'decided_by' => null,
            'decided_at' => null,
            'reason' => null,
            'notes' => null,
            'created_at' => '2026-01-02 10:00:00',
            'updated_at' => '2026-01-02 10:00:00',
        );
    }

    public function testBankAccountMappingCreateAndGetters(): void
    {
        $mapping = BankAccountMapping::create('b', 'a', 'i', 'CAD', 5);

        $this->assertSame(0, $mapping->getId());
        $this->assertSame(5, $mapping->getFAAccountId());
        $this->assertSame('b', $mapping->getBankId());
        $this->assertSame('a', $mapping->getAcctId());
        $this->assertSame('i', $mapping->getIntuBid());
        $this->assertSame('', $mapping->getAcctType());
        $this->assertSame('CAD', $mapping->getCurDef());
        $this->assertTrue($mapping->matches('b', 'a', 'i'));
        $this->assertFalse($mapping->matches('b', 'x', 'i'));
        $this->assertSame('bank:b|acct:a|intuit:i', $mapping->getIdentifierString());
        $this->assertSame(
            array(
                'id' => 0,
                'bank_account_id' => 5,
                'bankid' => 'b',
                'acctid' => 'a',
                'intu_bid' => 'i',
                'accttype' => '',
                'curdef' => 'CAD',
            ),
            $mapping->toDatabase()
        );
    }

    public function testBankAccountMappingFromDatabaseSnakeCase(): void
    {
        $mapping = BankAccountMapping::fromDatabase(array(
            'id' => 9,
            'bank_account_id' => 4,
            'bankid' => 'bank',
            'acctid' => 'acct',
            'intu_bid' => 'intu',
            'accttype' => 'CHECKING',
            'curdef' => 'USD',
        ));

        $this->assertSame(9, $mapping->getId());
        $this->assertSame(4, $mapping->getFAAccountId());
        $this->assertSame('CHECKING', $mapping->getAcctType());
        $this->assertSame('USD', $mapping->getCurDef());
    }

    public function testBankAccountMappingFromDatabaseCamelCaseFallbacks(): void
    {
        $mapping = BankAccountMapping::fromDatabase(array(
            'faAccountId' => 6,
            'bankId' => 'b2',
            'acctId' => 'a2',
            'intuBid' => 'i2',
            'acctType' => 'SAVINGS',
            'curDef' => 'EUR',
        ));

        $this->assertSame(6, $mapping->getFAAccountId());
        $this->assertSame('b2', $mapping->getBankId());
        $this->assertSame('SAVINGS', $mapping->getAcctType());
        $this->assertSame('EUR', $mapping->getCurDef());
    }

    public function testBankAccountMappingPartialMatches(): void
    {
        $mapping = BankAccountMapping::create('b', 'a', 'i', 'CAD', 1);

        $this->assertTrue($mapping->partiallyMatches('', '', ''));
        $this->assertTrue($mapping->partiallyMatches('b', '', ''));
        $this->assertFalse($mapping->partiallyMatches('nope', '', ''));
        $this->assertFalse($mapping->partiallyMatches('', 'nope', ''));
        $this->assertFalse($mapping->partiallyMatches('', '', 'nope'));
    }

    public function testBankAccountMappingIdentifierStringSkipsEmptyParts(): void
    {
        $mapping = BankAccountMapping::create('', 'a', '', 'CAD', 1);
        $this->assertSame('acct:a', $mapping->getIdentifierString());
    }

    public function testBankAccountMappingRejectsNonPositiveAccount(): void
    {
        $this->expectException(InvalidRepositoryStateException::class);
        BankAccountMapping::create('b', '', '', 'CAD', 0);
    }

    public function testBankAccountMappingRequiresAtLeastOneIdentifier(): void
    {
        $this->expectException(InvalidRepositoryStateException::class);
        BankAccountMapping::create('', '', '', 'CAD', 1);
    }

    public function testValidationResultValidAndHelpers(): void
    {
        $result = ValidationResult::valid();
        $this->assertTrue($result->isValid());
        $this->assertFalse($result->hasErrors());
        $this->assertSame(array(), $result->getErrors());
        $this->assertInstanceOf(DateTime::class, $result->getValidatedAt());

        $result->addFieldError('amount', 'bad');
        $result->addFieldError('amount', 'worse');
        $result->addFieldError('name', 'empty');
        $result->addError('general');
        $result->addWarning('warn');
        $result->recordRuleCheck('rule1', true);

        $this->assertFalse($result->isValid());
        $this->assertTrue($result->hasErrors());
        $this->assertTrue($result->hasWarnings());
        $this->assertSame(1, $result->getErrorCount());
        $this->assertSame(1, $result->getWarningCount());
        $this->assertSame(array('bad', 'worse'), $result->getFieldErrors('amount'));
        $this->assertSame(array(), $result->getFieldErrors('missing'));
        $this->assertCount(2, $result->getFieldErrors());
        $this->assertSame(array('general'), $result->getErrors());
        $this->assertSame(array('warn'), $result->getWarnings());
        $this->assertSame(array('rule1' => true), $result->getCheckedRules());
        // general errors (1) + field error groups (2)
        $this->assertSame(3, $result->getViolationCount());
        $this->assertStringContainsString('FAILED', $result->getSummary());
        $this->assertStringContainsString('general', $result->getSummary());
        $this->assertStringContainsString('warn', $result->getSummary());
    }

    public function testValidationResultInvalidAndFromValidation(): void
    {
        $invalid = ValidationResult::invalid('boom');
        $this->assertFalse($invalid->isValid());
        $this->assertSame(array('boom'), $invalid->getErrors());
        $this->assertStringContainsString('PASSED', ValidationResult::valid()->getSummary());

        $from = ValidationResult::fromValidation(
            false,
            array('e1'),
            array('w1'),
            array('r1' => 'fail')
        );
        $this->assertFalse($from->isValid());
        $this->assertSame(array('e1'), $from->getErrors());
        $this->assertSame(array('w1'), $from->getWarnings());
        $this->assertSame(array('r1' => 'fail'), $from->getRulesSummary());
    }

    public function testPaginatedTransactionResultValid(): void
    {
        $transactions = array('TX1' => array('a'), 'TX2' => array('b'));
        $result = new PaginatedTransactionResult($transactions, 10, 2, 5, 2, 2);

        $this->assertSame($transactions, $result->transactions);
        $this->assertSame(10, $result->total_count);
        $this->assertSame(2, $result->current_page);
        $this->assertSame(5, $result->total_pages);
        $this->assertSame(2, $result->offset);
        $this->assertSame(2, $result->limit);
        $this->assertTrue($result->hasNextPage());
        $this->assertTrue($result->hasPreviousPage());
        $this->assertSame(2, $result->count());
        $this->assertSame(array('TX1', 'TX2'), array_keys(iterator_to_array($result)));
    }

    public function testPaginatedTransactionResultFirstPageAndLastPage(): void
    {
        $first = new PaginatedTransactionResult(array(), 0, 1, 0, 0, 1);
        $this->assertFalse($first->hasNextPage());
        $this->assertFalse($first->hasPreviousPage());

        $last = new PaginatedTransactionResult(array(), 4, 2, 2, 0, 2);
        $this->assertFalse($last->hasNextPage());
    }

    /**
     * @dataProvider invalidPaginationProvider
     */
    public function testPaginatedTransactionResultRejectsInvalid(
        array $transactions,
        int $totalCount,
        int $currentPage,
        int $totalPages,
        int $offset,
        int $limit
    ): void {
        $this->expectException(\InvalidArgumentException::class);
        new PaginatedTransactionResult($transactions, $totalCount, $currentPage, $totalPages, $offset, $limit);
    }

    public function invalidPaginationProvider(): array
    {
        return array(
            'negative total' => array(array(), -1, 1, 1, 0, 1),
            'zero page' => array(array(), 0, 0, 0, 0, 1),
            'negative pages' => array(array(), 0, 1, -1, 0, 1),
            'negative offset' => array(array(), 0, 1, 0, -1, 1),
            'zero limit' => array(array(), 0, 1, 0, 0, 0),
            'page beyond pages' => array(array(), 0, 3, 2, 0, 1),
        );
    }

    public function testOperationTypesRegistry(): void
    {
        $registry = OperationTypesRegistry::getInstance();
        $this->assertSame($registry, OperationTypesRegistry::getInstance());

        $registry->addType('cov_key', 'Coverage Label');
        $this->assertSame('Coverage Label', $registry->getLabel('cov_key'));
        $this->assertTrue($registry->isValid('cov_key'));
        $this->assertNull($registry->getLabel('does_not_exist'));
        $this->assertFalse($registry->isValid('does_not_exist'));
        $this->assertArrayHasKey('cov_key', $registry->getTypes());
    }

    public function testPartnerMatchResultScoring(): void
    {
        $partner = new PartnerEntity(1, 'Acme', PartnerType::SUPPLIER);

        $empty = new PartnerMatchResult($partner);
        $this->assertSame(0.0, $empty->totalScore());
        $this->assertSame($partner, $empty->partner());
        $this->assertFalse($empty->isAutoSelectable());

        $zeroBase = new PartnerMatchResult($partner, 0.5, array('occurrence' => 2.0));
        $this->assertSame(0.0, $zeroBase->totalScore());

        $scored = new PartnerMatchResult($partner, 0.8, array(
            'substring' => 1.0,
            'keyword' => 2.0,
            'account' => 3.0,
            'occurrence' => 2.0,
            'recency' => 0.5,
            'clustering' => 1.0,
        ));
        $this->assertSame(6.0, $scored->totalScore());
        $this->assertSame(0.8, $scored->confidence());
        $this->assertSame($scored->factors(), $scored->factors());
        $this->assertTrue($scored->isAutoSelectable());

        $clampedHigh = new PartnerMatchResult($partner, 5.0);
        $this->assertSame(1.0, $clampedHigh->confidence());
        $clampedLow = new PartnerMatchResult($partner, -5.0);
        $this->assertSame(0.0, $clampedLow->confidence());
    }

    public function testPartnerMatchResultIsImmutable(): void
    {
        $partner = new PartnerEntity(1, 'Acme', PartnerType::SUPPLIER);
        $result = new PartnerMatchResult($partner);

        $this->expectException(\Error::class);
        $result->anything = 'x';
    }

    public function testDuplicateTransactionStateMachine(): void
    {
        $duplicate = DuplicateTransaction::fromDatabaseRow($this->sampleDuplicateRow());

        $this->assertSame(7, $duplicate->getDuplicateId());
        $this->assertSame('TX-1', $duplicate->getTransactionCode());
        $this->assertSame('2026-01-02', $duplicate->getTransDate()->format('Y-m-d'));
        $this->assertSame(12.5, $duplicate->getAmount());
        $this->assertSame('Acme', $duplicate->getCounterpartyName());
        $this->assertSame('desc', $duplicate->getDescription());
        $this->assertSame(3, $duplicate->getBankAccountId());
        $this->assertSame('SUPPLIER', $duplicate->getPartnerType());
        $this->assertSame('MT-1', $duplicate->getMatchedToCode());
        $this->assertSame(91.5, $duplicate->getConfidenceScore());
        $this->assertTrue($duplicate->isPending());
        $this->assertFalse($duplicate->isApproved());
        $this->assertNull($duplicate->getDecidedBy());
        $this->assertInstanceOf(DateTime::class, $duplicate->getCreatedAt());
        $this->assertInstanceOf(DateTime::class, $duplicate->getUpdatedAt());

        $duplicate->setDescription('new desc');
        $this->assertSame('new desc', $duplicate->getDescription());
        $duplicate->setPartnerType('CUSTOMER');
        $this->assertSame('CUSTOMER', $duplicate->getPartnerType());
        $duplicate->setMatchDetails('MT-2', 55.0, 'FUZZY_MATCH');
        $this->assertSame('MT-2', $duplicate->getMatchedToCode());
        $this->assertSame(55.0, $duplicate->getConfidenceScore());

        $duplicate->approve('alice');
        $this->assertSame(DuplicateTransaction::STATUS_APPROVED, $duplicate->getDecisionStatus());
        $this->assertTrue($duplicate->isApproved());
        $this->assertSame('alice', $duplicate->getDecidedBy());
        $this->assertSame('Approved', $duplicate->toArray()['reason']);
        $this->assertNotNull($duplicate->toArray()['decided_at']);
    }

    public function testDuplicateTransactionRejectAndInvestigate(): void
    {
        $rejected = DuplicateTransaction::fromDatabaseRow($this->sampleDuplicateRow());
        $rejected->reject('bob', 'not a duplicate');
        $this->assertSame(DuplicateTransaction::STATUS_REJECTED, $rejected->getDecisionStatus());
        $this->assertSame('not a duplicate', $rejected->toArray()['reason']);

        $investigate = DuplicateTransaction::fromDatabaseRow($this->sampleDuplicateRow());
        $investigate->flagForInvestigation('carol', 'check later');
        $this->assertSame(DuplicateTransaction::STATUS_INVESTIGATE, $investigate->getDecisionStatus());
        $this->assertSame('check later', $investigate->toArray()['reason']);
        $this->assertSame('check later', $investigate->toArray()['notes']);
    }

    public function testDuplicateTransactionRejectsDoubleDecision(): void
    {
        $this->expectException(\DomainException::class);
        $duplicate = DuplicateTransaction::fromDatabaseRow($this->sampleDuplicateRow());
        $duplicate->approve('alice');
        $duplicate->reject('bob', 'nope');
    }

    public function testDuplicateTransactionRejectsSecondApprove(): void
    {
        $this->expectException(\DomainException::class);
        $duplicate = DuplicateTransaction::fromDatabaseRow($this->sampleDuplicateRow());
        $duplicate->approve('alice');
        $duplicate->approve('bob');
    }

    public function testDuplicateTransactionRejectWhenApproved(): void
    {
        $this->expectException(\DomainException::class);
        $duplicate = DuplicateTransaction::fromDatabaseRow($this->sampleDuplicateRow());
        $duplicate->approve('alice');
        $duplicate->flagForInvestigation('bob', 'nope');
    }

    public function testDuplicateTransactionToArrayAndNoDecidedAt(): void
    {
        $row = $this->sampleDuplicateRow();
        $row['decided_at'] = '2026-02-03 04:05:06';
        $row['confidence_score'] = 0;
        $duplicate = DuplicateTransaction::fromDatabaseRow($row);

        $this->assertNull($duplicate->getConfidenceScore());
        $array = $duplicate->toArray();
        $this->assertSame(7, $array['duplicate_id']);
        $this->assertSame('2026-01-02', $array['trans_date']);
    }

    public function testReviewDecisionRoundTrip(): void
    {
        $decidedAt = new DateTimeImmutable('2026-01-01 12:00:00', new \DateTimeZone('UTC'));
        $decision = new ReviewDecision(5, 'APPROVED', 'alice', $decidedAt, 'why', 'notes');

        $array = $decision->toArray();
        $this->assertSame(5, $array['transaction_id']);
        $this->assertSame('APPROVED', $array['decision_status']);
        $this->assertSame('2026-01-01 12:00:00', $array['decided_at']);

        $restored = ReviewDecision::fromArray($array);
        $this->assertSame(5, $restored->transactionId);
        $this->assertSame('why', $restored->reason);
        $this->assertSame('notes', $restored->notes);
    }

    public function testDuplicateReviewDisplayRoundTrip(): void
    {
        $display = new DuplicateReviewDisplay(
            1,
            'TX',
            10.0,
            '2026-01-01',
            'PENDING',
            null,
            null,
            null,
            90.0,
            2,
            '2026-01-01 00:00:00'
        );
        $this->assertTrue($display->isPending());
        $this->assertFalse($display->isReviewed());
        $this->assertArrayHasKey('counterparty_name', $display->toArray());

        $from = DuplicateReviewDisplay::fromArray(array(
            'id' => 2,
            'transaction_code' => 'TX2',
            'amount' => '5.5',
            'trans_date' => '2026-01-02',
            'decision_status' => 'APPROVED',
            'confidence_score' => '80',
            'matched_transaction_count' => '3',
            'created_at' => '2026-01-02 00:00:00',
            'decided_by' => 'alice',
            'decided_at' => '2026-01-03',
            'reason' => 'ok',
            'counterparty_name' => 'Acme',
        ));
        $this->assertFloatEquals(5.5, $from->amount);
        $this->assertTrue($from->isReviewed());
        $this->assertSame('alice', $from->decidedBy);
        $this->assertSame('Acme', $from->counterpartyName);
    }

    public function testDuplicateReviewDisplayFromArrayMissingKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DuplicateReviewDisplay::fromArray(array('id' => 1));
    }

    public function testPostingResultDTOFactories(): void
    {
        $posted = PostingResultDTO::posted(1, 100);
        $this->assertTrue($posted->isSuccessful());
        $this->assertSame(100, $posted->mainTransactionId);
        $this->assertNotNull($posted->postedAt);

        $skipped = PostingResultDTO::skipped(2, 'no');
        $this->assertTrue($skipped->isSkipped());
        $this->assertSame('no', $skipped->errorMessage);

        $error = PostingResultDTO::error(3, 'boom', 2);
        $this->assertTrue($error->isFailed());
        $this->assertSame(2, $error->retryCount);

        $held = PostingResultDTO::held(4, 'manual');
        $this->assertTrue($held->isHeld());
        $this->assertSame('manual', $held->errorMessage);
    }

    public function testPostingResultDTOFromArrayVariants(): void
    {
        $immutable = new DateTimeImmutable('2026-01-01T00:00:00+00:00');
        $fromImmutable = PostingResultDTO::fromArray(array(
            'duplicate_id' => '9',
            'posted_status' => 'POSTED',
            'main_transaction_id' => '22',
            'posted_at' => $immutable,
            'error_message' => null,
            'retry_count' => '1',
        ));
        $this->assertSame(9, $fromImmutable->duplicateId);
        $this->assertSame(22, $fromImmutable->mainTransactionId);
        $this->assertSame(1, $fromImmutable->retryCount);
        $this->assertSame($immutable, $fromImmutable->postedAt);

        $fromString = PostingResultDTO::fromArray(array(
            'duplicate_id' => 10,
            'posted_status' => 'SKIPPED',
            'posted_at' => '2026-01-02T00:00:00+00:00',
        ));
        $this->assertInstanceOf(DateTimeImmutable::class, $fromString->postedAt);
        $this->assertNull($fromString->mainTransactionId);

        $noPostedAt = PostingResultDTO::fromArray(array(
            'duplicate_id' => 11,
            'posted_status' => 'HELD',
            'posted_at' => '',
        ));
        $this->assertNull($noPostedAt->postedAt);

        $array = $posted = PostingResultDTO::posted(12, 13)->toArray();
        $this->assertSame(12, $array['duplicate_id']);
        $this->assertSame('POSTED', $array['posted_status']);
        $this->assertSame(0, $array['retry_count']);
    }

    public function testDomainEventAndDuplicateDecisionMade(): void
    {
        $decidedAt = new DateTimeImmutable('2026-01-01 00:00:00', new \DateTimeZone('UTC'));
        $event = new DuplicateDecisionMade(5, 'PENDING', 'APPROVED', 'alice', $decidedAt, 'ok');

        $this->assertSame(DuplicateDecisionMade::class, $event->getEventType());
        $this->assertStringStartsWith('event_', $event->eventId);

        $array = $event->toArray();
        $this->assertSame(5, $array['transaction_id']);
        $this->assertSame('APPROVED', $array['new_status']);
        $this->assertSame('2026-01-01 00:00:00', $array['decided_at']);

        $restored = DuplicateDecisionMade::fromArray($array);
        $this->assertSame(5, $restored->transactionId);
        $this->assertSame('ok', $restored->reason);

        $noReason = DuplicateDecisionMade::fromArray(array(
            'transaction_id' => 6,
            'previous_status' => 'PENDING',
            'new_status' => 'REJECTED',
            'decided_by' => 'bob',
            'decided_at' => '2026-01-01 00:00:00',
        ));
        $this->assertNull($noReason->reason);
    }

    public function testExceptionDisplayNotifierWithAndWithoutContext(): void
    {
        // display_notification() exists in the test stubs, so notify() takes the
        // FA UI branch. The error_log fallback (line 26) cannot be reached while
        // that function is defined globally.
        ExceptionDisplayNotifier::notify(new \RuntimeException('boom'), 'file.php', 10);
        ExceptionDisplayNotifier::notify(new \RuntimeException('boom'), 'file.php', 11, 'context');
        $this->assertTrue(true);
    }

    public function testInvalidReasonExceptionFactories(): void
    {
        $this->assertSame(1002, InvalidReasonException::reasonRequired()->getCode());
        $tooLong = InvalidReasonException::reasonTooLong(600, 500);
        $this->assertSame(1003, $tooLong->getCode());
        $this->assertStringContainsString('600', $tooLong->getMessage());
        $this->assertSame(1004, InvalidReasonException::invalidCharacters()->getCode());
    }

    public function testPartnerExceptionFactories(): void
    {
        $this->assertStringContainsString('42', PartnerNotFoundException::byId(42)->getMessage());
        $this->assertStringContainsString('Acme', PartnerNotFoundException::byName('Acme')->getMessage());

        $previous = new \RuntimeException('db down');
        $persistence = PartnerPersistenceException::fromThrowable($previous, 'insert');
        $this->assertStringContainsString('insert', $persistence->getMessage());
        $this->assertSame($previous, $persistence->getPrevious());
        $this->assertStringContainsString('identity', PartnerPersistenceException::updateWithoutId()->getMessage());
        $this->assertStringContainsString('not found', PartnerPersistenceException::deleteNotFound()->getMessage());

        $this->assertStringContainsString('empty', PartnerValidationException::emptyName()->getMessage());
        $this->assertStringContainsString('-1', PartnerValidationException::invalidOccurrenceCount(-1)->getMessage());
        $this->assertStringContainsString(
            '255',
            PartnerValidationException::nameExceedsMaxLength(300)->getMessage()
        );

        $training = TrainingException::databaseError($previous);
        $this->assertSame($previous, $training->getPrevious());
        $this->assertStringContainsString('no partners', TrainingException::noPartnersFound()->getMessage());
        $this->assertStringContainsString('dry-run', TrainingException::invalidDryRunOption(null)->getMessage());
    }

    private function assertFloatEquals(float $expected, float $actual): void
    {
        $this->assertSame($expected, $actual);
    }
}
