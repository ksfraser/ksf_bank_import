<?php
/**
 * BankTransferTransactionHandler.php
 * 
 * Handles Bank Transfer (BT) transactions for internal transfers between bank accounts.
 * Bank transfers represent money moving from one bank account to another within the same
 * organization, using FrontAccounting's bank transfer functionality.
 * 
 * Transaction Direction:
 * - Credit (C): Money coming IN to our account (FROM partner account TO our account)
 * - Debit (D): Money going OUT of our account (FROM our account TO partner account)
 * 
 * Processing Flow:
 * 1. Validate required fields (amount, DC type, partner bank account ID)
 * 2. Create fa_bank_transfer object
 * 3. Set FROM/TO accounts based on transaction direction
 * 4. Set amount, date, and memo
 * 5. Generate unique reference
 * 6. Execute bank transfer
 * 7. Update transaction status and partner data
 * 
 * @author KS Fraser
 * @package Ksfraser\FaBankImport\Handlers
 */

namespace Ksfraser\FaBankImport\Handlers;

use Ksfraser\FaBankImport\Results\TransactionResult;
use Ksfraser\PartnerTypes\PartnerTypeInterface;
use Ksfraser\PartnerTypes\BankTransferPartnerType;

/**
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
 */
class BankTransferTransactionHandler extends AbstractTransactionHandler
{
    /**
     * Get the partner type instance for Bank Transfer transactions
     * 
     * @return PartnerTypeInterface Returns BankTransferPartnerType value object
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
     */
    protected function getPartnerTypeInstance(): PartnerTypeInterface
    {
        return new BankTransferPartnerType();
    }

    /**
     * Process a Bank Transfer transaction
     * 
     * @param array $transaction Complete transaction record from bi_transactions
     * @param array $transactionPostData Filtered POST data for this transaction
     * @param int $transactionId The transaction ID
     * @param string $collectionIds Collection IDs string
     * @param array $ourAccount Bank account information
     * 
     * @return TransactionResult Success result with links, or error result
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
     */
    public function process(
        array $transaction,
        array $transactionPostData,
        int $transactionId,
        string $collectionIds,
        array $ourAccount
    ): TransactionResult {
        // Validate required fields
        if (empty($transaction['transactionAmount'])) {
            return $this->createErrorResult(
                'Missing required field: transactionAmount'
            );
        }

        if (empty($transaction['transactionDC'])) {
            return $this->createErrorResult(
                'Missing required field: transactionDC'
            );
        }

        // Extract partner ID (other bank account ID)
        try {
            $partnerBankAccountId = $this->extractPartnerId($transactionPostData);
        } catch (\Throwable $e) {
            return $this->createErrorResult(
                'Partner bank account ID is required for bank transfers'
            );
        }

        // Load external fa_bank_transfer class
        //
        // The class file lives in the sibling ksf_modules_common tree. When it
        // is present (production) it is loaded normally; when absent (tests,
        // where the transfer object is provided by an overridable factory)
        // fall back to an already-declared class. The class_exists check below
        // remains the real gate either way.
        $faClassPath = $this->getFaBankTransferClassPath();
        if (is_file($faClassPath)) {
            $inc = require_once($faClassPath);
        } else {
            $inc = true;
        }
        
        if (!$inc || !class_exists('fa_bank_transfer')) {
            return $this->createErrorResult(
                'Failed to load fa_bank_transfer class'
            );
        }

        // Process the bank transfer
        return $this->processBankTransfer(
            $transaction,
            $partnerBankAccountId,
            $transactionPostData,
            $ourAccount,
            $transactionId,
            $collectionIds
        );
    }

    /**
     * Create the fa_bank_transfer helper object.
     *
     * Kept as an overridable factory so tests can inject a controllable
     * double without depending on global class-declaration order (phpunit
     * loads the composer autoload — and therefore any FA-mock package —
     * before the test bootstrap can declare its own version of the class).
     *
     * @return object fa_bank_transfer instance
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
     */
    protected function createBankTransfer()
    {
        return new \fa_bank_transfer();
    }

    /**
     * Get the path to the fa_bank_transfer class file
     * 
     * @return string Path to the class file
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
     */
    protected function getFaBankTransferClassPath(): string
    {
        /*
         * ksf_modules_common lives next to this module:
         *   dev  : <repo>/src/Ksfraser/FaBankImport/handlers -> ../../../.. -> <repo>, then ../ksf_modules_common
         *   prod : <fa_root>/modules/ksf_bank_import/src/Ksfraser/FaBankImport/handlers -> ../../../.. -> <fa_root>/modules/ksf_bank_import,
         *          then ../ksf_modules_common
         * The previous path (dirname(__DIR__, 2) . '/../ksf_modules_common') resolved to
         * src/Ksfraser/ksf_modules_common, which does not exist, so the require failed.
         */
        return dirname(__DIR__, 4) . '/../ksf_modules_common/class.fa_bank_transfer.php';
    }

    /**
     * Process a bank transfer transaction
     * 
     * Creates a fa_bank_transfer object, sets FROM/TO accounts based on direction,
     * and executes the transfer in FrontAccounting.
     * 
     * @param array $transaction Complete transaction data
     * @param int $partnerBankAccountId Partner bank account ID
     * @param array $transactionPostData Filtered POST data
     * @param array $ourAccount Our bank account information
     * @param int $transactionId Transaction ID
     * @param string $collectionIds Collection IDs
     * 
     * @return TransactionResult Success with link or error
 * @BABOK FR-PROC-007 | BR-PROC-001 | UAT-PROC-001
     */
    private function processBankTransfer(
        array $transaction,
        int $partnerBankAccountId,
        array $transactionPostData,
        array $ourAccount,
        int $transactionId,
        string $collectionIds
    ): TransactionResult {
        // Create bank transfer object
        $bttrf = $this->createBankTransfer();
        
        try {
            // Set transaction type
            $bttrf->set("trans_type", ST_BANKTRANSFER);
            
            // Determine FROM/TO accounts based on transaction direction
            $transactionDC = $transaction['transactionDC'];

            // Bank-sent direction may be ambiguous ('B' for bank transfer) when the
            // OFX/QFX parser cannot distinguish "Transfer To" from "Transfer From".
            // In that case, inspect the memo/name for direction keywords:
            //   "Transfer To ..."  = money going OUT  (Debit/D)
            //   "Transfer From ..." = money coming IN  (Credit/C)
            $directionResolved = false;
            if ($transactionDC === 'B') {
                $searchText = strtoupper((
                    $transaction['transactionTitle'] ?? ''
                ) . ' ' . (
                    $transaction['memo'] ?? ''
                ) . ' ' . (
                    $transactionPostData['comment'] ?? ''
                ));
                if (strpos($searchText, 'TRANSFER TO') !== false) {
                    $transactionDC = 'D';
                    $directionResolved = true;
                } elseif (strpos($searchText, 'TRANSFER FROM') !== false) {
                    $transactionDC = 'C';
                    $directionResolved = true;
                }
            }

            if ($transactionDC === 'C' || ($transactionDC === 'B' && !$directionResolved)) {
                // Credit: Money coming IN (FROM partner TO our account)
                // Fallback: ambiguous 'B' with no memo direction defaults to credit
                $bttrf->set("ToBankAccount", $ourAccount['id']);
                $bttrf->set("FromBankAccount", $partnerBankAccountId);
            } elseif ($transactionDC === 'D') {
                // Debit: Money going OUT (FROM our account TO partner)
                $bttrf->set("FromBankAccount", $ourAccount['id']);
                $bttrf->set("ToBankAccount", $partnerBankAccountId);
            } else {
                return $this->createErrorResult(
                    "Invalid transaction DC type: " . $transaction['transactionDC'] .
                    ($directionResolved ? ' (could not resolve from memo)' : '')
                );
            }
            
            // Set amount and date
            $bttrf->set("amount", $transaction['transactionAmount']);
            $bttrf->set("trans_date", $transaction['valueTimestamp']);

			// Calculate target amount (handles currency conversion for different currency accounts)
			require_once('Services/BankTransferAmountCalculator.php');
			$calculator = new \KsfBankImport\Services\BankTransferAmountCalculator();
			$target_amount = $calculator->calculateTargetAmount(
						$bttrf->get("FromBankAccount"),
						$bttrf->get("ToBankAccount"),
						$transaction['transactionAmount'],
						$transaction['valueTimestamp']
					);
			$bttrf->set("target_amount", $target_amount);
            
            // Build comprehensive memo
            $comment = $transactionPostData['comment'] ?? '';
            $transactionTitle = $transaction['transactionTitle'] ?? '';
            $transactionCode = $transaction['transactionCode'] ?? '';
            $memo = $transaction['memo'] ?? '';
            
            $fullMemo = sprintf(
                "%s :: %s::%s::%s",
                $comment,
                $transactionTitle,
                $transactionCode,
                $memo
            );
            
            $bttrf->set("memo_", $fullMemo);
            
        } catch (\Throwable $e) {
            return $this->createErrorResult(
                'Failed to configure bank transfer: ' . $e->getMessage()
            );
        }
        
        // Get next reference number
        try {
            $bttrf->getNextRef();
        } catch (\Throwable $e) {
            return $this->createErrorResult(
                'Failed to get reference number: ' . $e->getMessage()
            );
        }
        
        // Execute the bank transfer
        begin_transaction();
        
        try {
            // can_process validation is built into add_bank_transfer
            $bttrf->add_bank_transfer();
            
            $transNo = $bttrf->get("trans_no");
            $transType = $bttrf->get("trans_type");
            
            // Get counterparty information
            $counterpartyArr = get_trans_counterparty($transNo, $transType);
            
            // Update transaction status
            update_transactions(
                $transactionId,
                $collectionIds,
                self::STATUS_PROCESSED, // status = processed
                $transNo,
                $transType,
                false,
                true,
                "BT",
                $partnerBankAccountId
            );
            
            // Update bank partner data (short form with memo/reference)
            set_bank_partner_data(
                $bttrf->get("FromBankAccount"),
                $transType,
                $bttrf->get("ToBankAccount"),
                $memo
            );
            
            commit_transaction();
            
        } catch (\Throwable $e) {
            return $this->createErrorResult(
                'Failed to execute bank transfer: ' . $e->getMessage()
            );
        }
        
        // Build success message
        $direction = ($transaction['transactionDC'] === 'D') ? 'OUT' : 'IN';
        $message = sprintf(
            'Bank Transfer processed successfully (Trans #%d, %s)',
            $transNo,
            $direction
        );
        
        return $this->createSuccessResult(
            $transNo,
            $transType,
            $message,
            [
                'from_account' => $bttrf->get("FromBankAccount"),
                'to_account' => $bttrf->get("ToBankAccount"),
                'direction' => $direction,
                'view_gl_link' => "../../gl/view/gl_trans_view.php?type_id={$transType}&trans_no={$transNo}"
            ]
        );
    }
}
