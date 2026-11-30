<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\DataApi;

use Ksfraser\FaBankImport\Handlers\CustomerTransactionHandler;
use Ksfraser\FaBankImport\Tests\Unit\Processing\Support\FaStubRegistry;
use Ksfraser\FaBankImport\Tests\Unit\Processing\Support\ProcessingTestCase;

require_once dirname(__DIR__, 2) . '/Processing/Support/ProcessingTestCase.php';

/**
 * E-transfer and empty-memo branches of CustomerTransactionHandler.
 *
 * Covers the e-transfer auto-allocation path (including the
 * outstanding-balance filter) through namespaced db_* doubles.
 */
final class CustomerTransactionHandlerCoverageTest extends ProcessingTestCase
{
    private CustomerTransactionHandler $handler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ensureGlobalSumCharges();
        $this->handler = new CustomerTransactionHandler($this->referenceService());
    }

    private function transaction(string $memo, string $title = 'Payment', string $dc = 'C'): array
    {
        return array(
            'transactionDC' => $dc,
            'transactionAmount' => 50.0,
            'valueTimestamp' => '2026-01-01',
            'transactionTitle' => $title,
            'memo' => $memo,
        );
    }

    public function testEmptyMemoIsNotTreatedAsEtransfer(): void
    {
        FaStubRegistry::setReturn('sumCharges', 0.0);
        FaStubRegistry::setReturn('my_write_customer_payment', 78);

        $result = $this->handler->process(
            $this->transaction('', ''),
            array('partnerId' => 4),
            1,
            '1',
            array('id' => 3)
        );

        $this->assertTrue($result->isSuccess());
        $this->assertSame('Customer Payment Processed: 78', $result->getMessage());
    }

    public function testEtransferMemoAllocatesExactOutstandingInvoice(): void
    {
        FaStubRegistry::setReturn('sumCharges', 0.0);
        FaStubRegistry::setReturn('my_write_customer_payment', 78);
        FaStubRegistry::setReturn('db_fetch_assoc_rows', array(
            array('trans_no' => 9, 'tran_date' => '2025-12-01', 'ov_amount' => 50.0, 'alloc' => 0.0),
        ));

        $result = $this->handler->process(
            $this->transaction('E-TRANSFER;ACME;1'),
            array('partnerId' => 4),
            1,
            '1',
            array('id' => 3)
        );

        $this->assertTrue($result->isSuccess());
        $this->assertNotEmpty(FaStubRegistry::calls('add_cust_allocation'));
        $this->assertNotEmpty(FaStubRegistry::calls('update_debtor_trans_allocation'));
    }

    public function testEtransferMemoSkipsFullyAllocatedInvoices(): void
    {
        FaStubRegistry::setReturn('sumCharges', 0.0);
        FaStubRegistry::setReturn('my_write_customer_payment', 78);
        FaStubRegistry::setReturn('db_fetch_assoc_rows', array(
            array('trans_no' => 9, 'tran_date' => '2025-12-01', 'ov_amount' => 50.0, 'alloc' => 50.0),
            array('trans_no' => 10, 'tran_date' => '2025-11-01', 'ov_amount' => 10.0, 'alloc' => 0.0),
        ));

        $result = $this->handler->process(
            $this->transaction('INTERAC ACME'),
            array('partnerId' => 4),
            1,
            '1',
            array('id' => 3)
        );

        $this->assertTrue($result->isSuccess());
        $this->assertEmpty(FaStubRegistry::calls('add_cust_allocation'));
    }

    public function testNonCreditTransactionIsRejected(): void
    {
        $result = $this->handler->process(
            $this->transaction('Anything', 'X', 'D'),
            array('partnerId' => 4),
            1,
            '1',
            array('id' => 3)
        );

        $this->assertTrue($result->isError());
    }
}
