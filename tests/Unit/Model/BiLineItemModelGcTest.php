<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Model;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Model\BiLineItemModel;

/**
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
final class BiLineItemModelGcTest extends TestCase
{
    private function makeGcTransaction(array $overrides = []): array
    {
        return array_merge([
            'id' => 42,
            'transactionDC' => 'D',
            'transactionAmount' => 100.0,
            'memo' => 'GC test',
            'transactionTitle' => 'GC test',
            'transactionCode' => 'TXN-GC-001',
            'transactionCodeDesc' => 'GC test desc',
            'valueTimestamp' => '2026-01-15',
            'entryTimestamp' => '2026-01-15',
            'accountName' => 'My Checking',
            'our_account' => '1000',
            'currency' => 'CAD',
            'status' => 0,
            'fa_trans_type' => 0,
            'fa_trans_no' => 0,
            'source' => 'gc_journal',
            'gc_splits' => [
                [
                    'gc_split_id' => 1,
                    'line_no' => 1,
                    'total_lines' => 2,
                    'gc_account_code' => '1000',
                    'gc_account_name' => 'My Checking',
                    'split_amount' => 100.0,
                    'split_dc' => 'D',
                    'split_memo' => 'Payment from checking',
                    'is_bank_split' => 1,
                    'fa_gl_account' => '1000',
                ],
                [
                    'gc_split_id' => 2,
                    'line_no' => 2,
                    'total_lines' => 2,
                    'gc_account_code' => '5000',
                    'gc_account_name' => 'Office Expense',
                    'split_amount' => 100.0,
                    'split_dc' => 'C',
                    'split_memo' => 'Office supplies',
                    'is_bank_split' => 0,
                    'fa_gl_account' => null,
                ],
            ],
        ], $overrides);
    }

    private function makeNonGcTransaction(array $overrides = []): array
    {
        return array_merge([
            'id' => 43,
            'transactionDC' => 'D',
            'transactionAmount' => 100.0,
            'memo' => 'Regular txn',
            'transactionTitle' => 'Regular txn',
            'transactionCode' => 'TXN-REG-001',
            'transactionCodeDesc' => 'Regular',
            'valueTimestamp' => '2026-01-15',
            'entryTimestamp' => '2026-01-15',
            'accountName' => 'My Checking',
            'our_account' => '1000',
            'currency' => 'CAD',
            'status' => 0,
            'fa_trans_type' => 0,
            'fa_trans_no' => 0,
            'source' => 'duplicate_review',
            'gc_splits' => [],
        ], $overrides);
    }

    public function testIsGcTransactionReturnsTrueForGcJournal(): void
    {
        $model = new BiLineItemModel($this->makeGcTransaction());
        $this->assertTrue($model->isGcTransaction());
    }

    public function testIsGcTransactionReturnsFalseForNonGc(): void
    {
        $model = new BiLineItemModel($this->makeNonGcTransaction());
        $this->assertFalse($model->isGcTransaction());
    }

    public function testGetGcSplitsReturnsSplits(): void
    {
        $model = new BiLineItemModel($this->makeGcTransaction());
        $splits = $model->getGcSplits();
        $this->assertCount(2, $splits);
        $this->assertSame(1, $splits[0]['line_no']);
        $this->assertSame('1000', $splits[0]['gc_account_code']);
        $this->assertSame('My Checking', $splits[0]['gc_account_name']);
        $this->assertSame(100.0, $splits[0]['split_amount']);
        $this->assertSame('D', $splits[0]['split_dc']);
    }

    public function testGetGcUnmappedSplitCount(): void
    {
        $model = new BiLineItemModel($this->makeGcTransaction());
        $this->assertSame(1, $model->getGcUnmappedSplitCount());
    }

    public function testHasUnmappedGcSplits(): void
    {
        $gcModel = new BiLineItemModel($this->makeGcTransaction());
        $this->assertTrue($gcModel->hasUnmappedGcSplits());

        $noGcModel = new BiLineItemModel($this->makeNonGcTransaction());
        $this->assertFalse($noGcModel->hasUnmappedGcSplits());
    }

    public function testNoUnmappedWhenAllSplitsMapped(): void
    {
        $allMapped = $this->makeGcTransaction([
            'transactionTitle' => 'GC test',
            'gc_splits' => [
                [
                    'gc_split_id' => 1,
                    'line_no' => 1,
                    'total_lines' => 2,
                    'gc_account_code' => '1000',
                    'gc_account_name' => 'My Checking',
                    'split_amount' => 100.0,
                    'split_dc' => 'D',
                    'split_memo' => 'Payment',
                    'is_bank_split' => 1,
                    'fa_gl_account' => '1000',
                ],
                [
                    'gc_split_id' => 2,
                    'line_no' => 2,
                    'total_lines' => 2,
                    'gc_account_code' => '5000',
                    'gc_account_name' => 'Office Expense',
                    'split_amount' => 100.0,
                    'split_dc' => 'C',
                    'split_memo' => 'Supplies',
                    'is_bank_split' => 0,
                    'fa_gl_account' => '5000',
                ],
            ],
        ]);
        $model = new BiLineItemModel($allMapped);
        $this->assertSame(0, $model->getGcUnmappedSplitCount());
        $this->assertFalse($model->hasUnmappedGcSplits());
    }

    public function testSetPartnerTypeSetsGcForGcTransaction(): void
    {
        $model = new BiLineItemModel($this->makeGcTransaction());
        $model->setPartnerType();
        $this->assertSame('GC', $model->partnerType);
        $this->assertSame('GC Journal', $model->oplabel);
    }

    public function testSetPartnerTypeDoesNotOverrideGcForNonGc(): void
    {
        $model = new BiLineItemModel($this->makeNonGcTransaction());
        $model->setPartnerType();
        $this->assertSame('SP', $model->partnerType);
        $this->assertSame('Payment', $model->oplabel);
    }

    public function testSetAndGetAvailableFaGlAccounts(): void
    {
        $model = new BiLineItemModel($this->makeGcTransaction());
        $this->assertSame([], $model->getAvailableFaGlAccounts());

        $accounts = ['1000' => 'Bank Account', '5000' => 'Office Expense', '2000' => 'GST Collected'];
        $returned = $model->setAvailableFaGlAccounts($accounts);
        $this->assertSame($model, $returned); // fluent interface
        $this->assertSame($accounts, $model->getAvailableFaGlAccounts());
    }

    public function testAvailableFaGlAccountsDefaultsEmptyForNonGc(): void
    {
        $model = new BiLineItemModel($this->makeNonGcTransaction());
        $this->assertSame([], $model->getAvailableFaGlAccounts());
    }
}
