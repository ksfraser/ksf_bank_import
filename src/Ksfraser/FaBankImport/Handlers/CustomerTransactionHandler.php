<?php

/**
 * Customer Transaction Handler
 *
 * Handles processing of customer (CU) transactions in the bank import system.
 * Extracted from the large switch statement in process_statements.php (lines 205-371).
 *
 * @package    Ksfraser\FaBankImport\Handlers
 * @author     Original Author
 * @copyright  2025 KSF
 * @license    MIT
 * @version    1.0.0
 * @since      20251020
 */

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Handlers;

use Exception;
use Ksfraser\FaBankImport\Results\TransactionResult;
use Ksfraser\FaBankImport\Services\CustomerInvoiceAllocator;
use Ksfraser\PartnerTypes\PartnerTypeInterface;
use Ksfraser\PartnerTypes\CustomerPartnerType;

/**
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001

 * Customer Transaction Handler
 *
 * Single Responsibility: Process customer transactions only
 * 
 * Handles customer payments (Credit transactions only):
 * - Credit (C) - Customer Payment (ST_CUSTPAYMENT)
 * - Processes payment allocation against invoices
 * - Updates customer/branch partner data
 *
 * Design:
 * - Uses CustomerPartnerType value object for type safety
 * - Receives filtered transaction-specific POST data (not entire $_POST)
 * - Constructor validates partner type on instantiation (fail-fast)
 * - Only processes Credit transactions (customer payments)
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001
 */
class CustomerTransactionHandler extends AbstractTransactionHandler
{
    /**
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001
     * @inheritDoc
     *
     * Returns a CustomerPartnerType instance which provides:
     * - Short code: 'CU'
     * - Label: 'Customer'
     * - Description: 'Customer transactions (accounts receivable)'
     * - Priority: 20 (high priority - common type)
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001
     */
    protected function getPartnerTypeInstance(): PartnerTypeInterface
    {
        return new CustomerPartnerType();
    }

    /**
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001
     * @inheritDoc
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001
     */
    public function process(
        array $transaction,
        array $transactionPostData,
        int $transactionId,
        string $collectionIds,
        array $ourAccount
    ): TransactionResult {
        try {
            // Validate required data
            $this->validateTransaction($transaction);
            
            // Extract partner ID (customer ID)
            $partnerId = $this->extractPartnerId($transactionPostData);
            
            // Customer handler only processes Credit transactions (payments)
            if ($transaction['transactionDC'] !== 'C') {
                return $this->createErrorResult(
                    "Customer transactions must be Credit (C). Got: {$transaction['transactionDC']}"
                );
            }
            
            // Calculate bank charges
            $charge = $this->calculateCharge($transactionId);
            
            // Process customer payment
            return $this->processCustomerPayment(
                $transaction,
                $partnerId,
                $transactionPostData,
                $ourAccount,
                $transactionId,
                $collectionIds,
                $charge
            );
        } catch (Exception $e) {
            return $this->createErrorResult(
                'Error processing customer transaction: ' . $e->getMessage()
            );
        }
    }

    /**
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001
     * Process customer payment (Credit transaction)
     *
     * @param array $transaction Transaction data
     * @param int $partnerId Customer ID
     * @param array $transactionPostData Filtered POST data
     * @param array $ourAccount Bank account data
     * @param int $transactionId Transaction ID
     * @param string $collectionIds Collection IDs
     * @param float $charge Bank charge amount
     * @return TransactionResult Processing result
     * @throws Exception if processing fails
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001
     */
    private function processCustomerPayment(
        array $transaction,
        int $partnerId,
        array $transactionPostData,
        array $ourAccount,
        int $transactionId,
        string $collectionIds,
        float $charge
    ): TransactionResult {
        $trans_no = 0;
        $trans_type = ST_CUSTPAYMENT;
        
        // Get unique reference using service
        $reference = $this->referenceService->getUniqueReference($trans_type);
        
        // Extract branch ID and invoice number from POST data
        $branchId = $transactionPostData['partnerDetailId'] ?? 0;
        $invoiceNo = $transactionPostData['invoice'] ?? null;
        $comment = $transactionPostData['comment'] ?? '';
        
        // Build transaction title
        $memo = $transaction['transactionTitle'] ?? '';
        if (strlen($memo) < 4 && !empty($transaction['memo'])) {
            $memo .= " : " . $transaction['memo'];
        }
        if (!empty($comment)) {
            $memo .= "::" . $comment;
        }
        
        // Calculate amount
        $amount = user_numeric($transaction['transactionAmount']);
        $paymentDate = sql2date($transaction['valueTimestamp']);

        // Resolve allocation strategy: explicit invoice first, else e-transfer heuristic.
        $invoiceAllocations = [];
        if (!empty($invoiceNo)) {
            $invoiceAllocations[] = [
                'invoice_no' => $invoiceNo,
                'amount' => (float)$amount,
            ];
        } elseif ($this->isEtransferMemo($transaction)) {
            $invoiceAllocations = $this->resolveCustomerInvoiceAllocations(
                $partnerId,
                (string)$paymentDate,
                (float)$amount
            );
        }
        
        // Write customer payment
        $payment_id = my_write_customer_payment(
            $trans_no,
            $partnerId,
            $branchId,
            $ourAccount['id'],
            $paymentDate,
            $reference,
            $amount,
            $discount = 0,
            $memo,
            $rate = 0,
            user_numeric($charge),
            $bank_amount = 0,
            $trans_type
        );
        
        if (!$payment_id) {
            throw new Exception('Failed to create customer payment');
        }
        
        // Apply allocations: explicit invoice, or auto-selected for e-transfer memos.
        if (!empty($invoiceAllocations)) {
            foreach ($invoiceAllocations as $allocation) {
                $allocInvoiceNo = $allocation['invoice_no'];
                $allocAmount = (float)($allocation['amount'] ?? 0);
                // Defensive: the allocator only returns positive invoices, but a
                // future allocator change must never write a blank/zero allocation.
                // @codeCoverageIgnoreStart
                if (empty($allocInvoiceNo) || $allocAmount <= 0) {
                    continue;
                }
                // @codeCoverageIgnoreEnd

                add_cust_allocation(
                    $allocAmount,
                    ST_CUSTPAYMENT,
                    $payment_id,
                    ST_SALESINVOICE,
                    $allocInvoiceNo,
                    $partnerId,
                    $paymentDate
                );

                update_debtor_trans_allocation(ST_SALESINVOICE, $allocInvoiceNo, $partnerId);
            }

            update_debtor_trans_allocation(ST_CUSTPAYMENT, $payment_id, $partnerId);
        }
        
        // Update transaction status
        $counterparty_arr = get_trans_counterparty($payment_id, $trans_type);
        update_transactions(
            $transactionId,
            $collectionIds,
            1, // status
            $payment_id,
            $trans_type,
            false, // matched
            true,  // created
            'CU',
            $partnerId
        );
        
        // Update partner data (customer and branch)
        update_partner_data($partnerId, PT_CUSTOMER, $branchId, $transaction['memo'] ?? '');
        update_partner_data($partnerId, $trans_type, $branchId, $transaction['memo'] ?? '');
        
        $successMessage = $invoiceNo
            ? "Customer Payment Processed and Allocated to Invoice {$invoiceNo}: {$payment_id}"
            : "Customer Payment Processed: {$payment_id}";

        return $this->createSuccessResult(
            $payment_id,
            $trans_type,
            $successMessage,
            [
                'invoice_no' => $invoiceNo,
                'view_gl_link' => "../../gl/view/gl_trans_view.php?type_id={$trans_type}&trans_no={$payment_id}",
                'view_receipt_link' => "../../sales/view/view_receipt.php?type_id={$trans_type}&trans_no={$payment_id}",
                'allocate_link' => $invoiceNo ? null : "../../sales/allocations/customer_allocate.php?trans_no={$payment_id}&trans_type={$trans_type}&debtor_no={$partnerId}"
            ]
        );
    }

    /**
     * Detect e-transfer memos for the auto-allocation heuristic.
     *
     * @param array $transaction The parsed bank transaction
     * @return bool True when the memo identifies an e-transfer
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001
     */
    private function isEtransferMemo(array $transaction): bool
    {
        $memo = strtoupper((string)($transaction['memo'] ?? $transaction['transactionTitle'] ?? ''));
        if ($memo === '') {
            return false;
        }

        return strpos($memo, 'E-TRANSFER') !== false
            || strpos($memo, 'ETRANSFER') !== false
            || strpos($memo, 'INTERAC') !== false;
    }

    /**
     * Load the customer's outstanding invoices and resolve auto allocations.
     *
     * @param int $partnerId The customer (debtor) id
     * @param string $paymentDate The payment date (SQL format)
     * @param float $paymentAmount The payment amount
     * @return array<int,array{invoice_no:int,amount:float}> The resolved allocations
 * @BABOK FR-PROC-005 | BR-PROC-001 | UAT-PROC-001
     */
    private function resolveCustomerInvoiceAllocations(int $partnerId, string $paymentDate, float $paymentAmount): array
    {
        $sql = "SELECT trans_no, tran_date, ov_amount, alloc
                FROM " . TB_PREF . "debtor_trans
                WHERE type = " . ST_SALESINVOICE . "
                  AND debtor_no = " . db_escape($partnerId) . "
                  AND tran_date <= " . db_escape($paymentDate) . "
                ORDER BY tran_date DESC, trans_no DESC";

        $result = db_query($sql, 'Could not load customer invoices for allocation');
        $invoices = [];
        while ($row = db_fetch_assoc($result)) {
            $outstanding = (float)($row['ov_amount'] ?? 0) - (float)($row['alloc'] ?? 0);
            if ($outstanding <= 0) {
                continue;
            }

            $invoices[] = [
                'invoice_no' => (int)($row['trans_no'] ?? 0),
                'tran_date' => (string)($row['tran_date'] ?? ''),
                'amount' => $outstanding,
            ];
        }

        $allocator = new CustomerInvoiceAllocator();
        return $allocator->resolveAllocations($invoices, $paymentAmount, $paymentDate);
    }
}
