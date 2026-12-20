<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

use Ksfraser\FaBankImport\QueryBuilders\BiTransactionQueryBuilder;
use Ksfraser\FaBankImport\Specifications\BiTransactionSpecification;
use PHPUnit\Framework\TestCase;

final class BiTransactionQueryBuilderCoverageTest extends TestCase
{
    public function testCriteriaBuildersAccumulate(): void
    {
        $qb = (new BiTransactionQueryBuilder())
            ->where('bank_account_id', '=', 3)
            ->whereBetween('amount', 1, 10)
            ->whereIn('type', array('A', 'B'))
            ->whereIsNull('matched_at')
            ->whereIsNotNull('posted_at');

        $this->assertSame(5, $qb->getConditionCount());
        $this->assertTrue($qb->hasConditions());

        $criteria = $qb->getCriteria();
        $this->assertSame('BETWEEN', $criteria[1]['operator']);
        $this->assertSame(array(1, 10), $criteria[1]['value']);
        $this->assertSame(array('A', 'B'), $criteria[2]['value']);
        $this->assertNull($criteria[3]['value']);
    }

    public function testApplyFlattensLeafSpecifications(): void
    {
        $spec = BiTransactionSpecification::matched()
            ->and(BiTransactionSpecification::where('amount', '>', 5));

        $qb = (new BiTransactionQueryBuilder())->apply($spec);

        $this->assertGreaterThanOrEqual(2, $qb->getConditionCount());
        foreach ($qb->getCriteria() as $criterion) {
            $this->assertArrayHasKey('field', $criterion);
            $this->assertArrayHasKey('operator', $criterion);
        }
    }

    public function testSortingLimitOffsetAndPage(): void
    {
        $qb = (new BiTransactionQueryBuilder())
            ->orderBy('tran_date', 'desc')
            ->orderBy('trans_no')
            ->limit(20)
            ->offset(40);

        $this->assertSame(array(
            array('field' => 'tran_date', 'direction' => 'DESC'),
            array('field' => 'trans_no', 'direction' => 'ASC'),
        ), $qb->getSorting());
        $this->assertSame(20, $qb->getLimit());
        $this->assertSame(40, $qb->getOffset());
        $this->assertSame(3, $qb->getPage());

        $qb->page(2, 10);
        $this->assertSame(10, $qb->getLimit());
        $this->assertSame(10, $qb->getOffset());
        $this->assertSame(2, $qb->getPage());
    }

    public function testPageOneForNonPositiveLimit(): void
    {
        $qb = (new BiTransactionQueryBuilder())->limit(0)->offset(50);

        $this->assertSame(1, $qb->getPage());
    }

    public function testResetRestoresDefaults(): void
    {
        $qb = (new BiTransactionQueryBuilder())
            ->where('x', '=', 1)
            ->orderBy('x')
            ->limit(5)
            ->offset(5);

        $qb->reset();

        $this->assertFalse($qb->hasConditions());
        $this->assertSame(array(), $qb->getSorting());
        $this->assertSame(100, $qb->getLimit());
        $this->assertSame(0, $qb->getOffset());
    }

    public function testToArray(): void
    {
        $qb = (new BiTransactionQueryBuilder())->where('a', '=', 1)->limit(7)->offset(2);

        $this->assertSame(array(
            'criteria' => array(array('field' => 'a', 'operator' => '=', 'value' => 1)),
            'sorting' => array(),
            'limit' => 7,
            'offset' => 2,
        ), $qb->toArray());
    }

    public function testDebugStringEmpty(): void
    {
        $qb = (new BiTransactionQueryBuilder())->limit(0);

        $this->assertSame('', $qb->toDebugString());
    }

    public function testDebugStringFull(): void
    {
        $qb = (new BiTransactionQueryBuilder())
            ->where('a', '=', 1)
            ->where('b', '>', 2)
            ->orderBy('a', 'desc')
            ->orderBy('b')
            ->limit(10)
            ->offset(20);

        $this->assertSame(
            'WHERE a = ? AND b > ? ORDER BY a DESC, b ASC LIMIT 10 OFFSET 20',
            $qb->toDebugString()
        );
    }

    public function testDebugStringSortingWithoutWhereOrLimit(): void
    {
        $qb = (new BiTransactionQueryBuilder())->orderBy('a')->limit(0);

        $this->assertSame('ORDER BY a ASC', $qb->toDebugString());
    }
}
