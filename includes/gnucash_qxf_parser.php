<?php

/**
 * GnuCash QXF (XML) statement parser.
 *
 * Parses GnuCash QXF (XML) export files into statement objects compatible
 * with the FrontAccounting bank import pipeline.
 *
 * GnuCash QXF files contain:
 *   - <gnc:account> elements with account id, name, code, type, commodity
 *   - <gnc:transaction> elements with date, description, currency, splits
 *   - Each <trn:split> references an account via <sp:account><act:id>...</act:id></sp:account>
 *
 * Multiple splits within a single transaction are collapsed into one
 * imported transaction line; the first split determines the primary
 * account/memo, and subsequent splits are noted in the memo field.
 *
 * Direction (C=Credit/Deposit, D=Debit/Payment) is derived from the sign
 * of the split value: negative = debit (money out), positive = credit
 * (money in).
 *
 * Account matching: GnuCash account names/codes can be mapped to FrontAccounting
 * GL accounts via the admin screen or manual pairing during import review.
 *
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */

/**
 * GnuCash QXF statement parser.
 *
 * Extends the abstract parser class and returns an array of statement
 * objects compatible with the bank import pipeline.
 *
 * @package Ksfraser\FaBankImport\Views
 * @author Kevin Fraser
 * @since 2026-12-06
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 */
class gnucash_qxf_parser extends \parser
{
    /** @var string|null Bank name from file (if available) */
    protected $bank_from_file = null;

    /** @var string|null Bank ID from file (if available) */
    protected $bankid_from_file = null;

    /**
     * Get parser description for auto-discovery (FUT-008).
     *
     * @return array Parser config (name, select, optional)
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    public static function getParserInfo(): array
    {
        return array(
            'name' => 'GnuCash QXF format',
            'select' => array('bank_account' => 'Select bank account'),
            'optional' => array('bank_account'),
        );
    }

    /**
     * Parse GnuCash QXF XML content into statement objects.
     *
     * Each GnuCash transaction (with its splits) becomes one statement
     * transaction line. Splits sharing the same transaction GUID are
     * merged into a single transaction record; the first split's account
     * and memo are primary, additional splits are noted in the memo field.
     *
     * Direction (C=Credit/Deposit, D=Debit/Payment) is derived from the sign
     * of the split value: negative = debit (money out), positive = credit
     * (money in).
     *
     * @param string $content   QXF XML file content
     * @param array  $static_data Optional static data (bank account, etc.)
     * @param bool   $debug       Debug output flag
     * @return array<int, statement> Array of statement objects
     */
    public function parse($content, $static_data = array(), $debug = false)
    {
        if (empty(trim($content))) {
            return array();
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content);
        if ($xml === false) {
            $errors = libxml_get_errors();
            $msg = 'Failed to parse GnuCash QXF XML: ' .
                (count($errors) ? $errors[0]->message : 'unknown error');
            trigger_error($msg, E_USER_WARNING);
            libxml_clear_errors();
            return array();
        }
        libxml_clear_errors();

        // Build account lookup: GUID => account info
        // Using xpath() with local-name() to avoid namespace issues.
        // //*[local-name()="account"] matches both <gnc:account> definitions
        // and <sp:account> split references. Skip the latter (no <act:name>)
        // so they don't overwrite the definition's name with empty.
        $accounts = array();
        $acctNodes = $xml->xpath('//*[local-name()="account"]');
        foreach ($acctNodes as $acctNode) {
            $acctIdNodes = $acctNode->xpath('./*[local-name()="id"]');
            $acctNameNodes = $acctNode->xpath('./*[local-name()="name"]');
            // <sp:account> split references have no <act:name> — skip them
            if (count($acctNameNodes) === 0) {
                continue;
            }
            $acctCodeNodes = $acctNode->xpath('./*[local-name()="code"]');
            $acctTypeNodes = $acctNode->xpath('./*[local-name()="type"]');
            $acctCurrNodes = $acctNode->xpath('./*[local-name()="commodity"]/*[local-name()="id"]');
            $acctId = isset($acctIdNodes[0]) ? (string)$acctIdNodes[0] : '';
            $acctName = isset($acctNameNodes[0]) ? (string)$acctNameNodes[0] : '';
            $acctCode = isset($acctCodeNodes[0]) ? (string)$acctCodeNodes[0] : '';
            $acctType = isset($acctTypeNodes[0]) ? (string)$acctTypeNodes[0] : '';
            $acctCurrency = isset($acctCurrNodes[0]) ? (string)$acctCurrNodes[0] : '';
            $accounts[$acctId] = array(
                'id' => $acctId,
                'name' => $acctName,
                'code' => $acctCode,
                'type' => $acctType,
                'currency' => $acctCurrency,
            );
        }

        // Collect transactions by GUID to group splits
        $transactions = array();
        $trnNodes = $xml->xpath('//*[local-name()="transaction"]');
        foreach ($trnNodes as $trnNode) {
            $trnIdNodes = $trnNode->xpath('./*[local-name()="id"]');
            $trnId = isset($trnIdNodes[0]) ? (string)$trnIdNodes[0] : '';
            $datePostedNodes = $trnNode->xpath('./*[local-name()="date-posted"]/*[local-name()="date"]');
            $datePosted = isset($datePostedNodes[0]) ? (string)$datePostedNodes[0] : '';
            $enterDateNodes = $trnNode->xpath('./*[local-name()="enter-date"]/*[local-name()="date"]');
            $enterDate = isset($enterDateNodes[0]) ? (string)$enterDateNodes[0] : '';
            $descNodes = $trnNode->xpath('./*[local-name()="description"]');
            $description = isset($descNodes[0]) ? trim((string)$descNodes[0]) : '';
            $currNodes = $trnNode->xpath('./*[local-name()="currency"]/*[local-name()="id"]');
            $currency = isset($currNodes[0]) ? (string)$currNodes[0] : '';

            // Collect all splits for this transaction
            $splits = array();
            $splitsNodes = $trnNode->xpath('./*[local-name()="splits"]/*[local-name()="split"]');
            foreach ($splitsNodes as $splitNode) {
                $splitIdNodes = $splitNode->xpath('./*[local-name()="id"]');
                $splitId = isset($splitIdNodes[0]) ? (string)$splitIdNodes[0] : '';
                $splitMemoNodes = $splitNode->xpath('./*[local-name()="name"]');
                $splitMemo = isset($splitMemoNodes[0]) ? trim((string)$splitMemoNodes[0]) : '';

                $valueNodes = $splitNode->xpath('./*[local-name()="value"]');
                $valueNum = '0';
                $valueDen = '1';
                if (isset($valueNodes[0])) {
                    // QXF format: <sp:value><comm:num>500000</comm:num><comm:den>100</comm:den></sp:value>
                    $valueNumNodes = $valueNodes[0]->xpath('./*[local-name()="num"]');
                    $valueDenNodes = $valueNodes[0]->xpath('./*[local-name()="den"]');
                    $valueNum = isset($valueNumNodes[0]) ? (string)$valueNumNodes[0] : null;
                    $valueDen = isset($valueDenNodes[0]) ? (string)$valueDenNodes[0] : null;

                    // Native .gnucash format: <split:value>500000/100</split:value> (fraction as text)
                    if ($valueNum === null || $valueDen === null) {
                        $valText = trim((string)$valueNodes[0]);
                        if (strpos($valText, '/') !== false) {
                            $parts = explode('/', $valText, 2);
                            $valueNum = $parts[0] ?? '0';
                            $valueDen = $parts[1] ?? '1';
                        } else {
                            $valueNum = $valText;
                            $valueDen = '1';
                        }
                    }
                }
                $value = ($valueDen != 0) ? (float)$valueNum / (float)$valueDen : 0.0;

                $splitAcctNodes = $splitNode->xpath('./*[local-name()="account"]/*[local-name()="id"]');
                $acctRef = isset($splitAcctNodes[0]) ? (string)$splitAcctNodes[0] : '';
                $acctInfo = isset($accounts[$acctRef]) ? $accounts[$acctRef] : array(
                    'name' => 'Unknown Account',
                    'code' => '',
                    'type' => '',
                    'currency' => '',
                );

                $splits[] = array(
                    'id' => $splitId,
                    'memo' => $splitMemo,
                    'value' => $value,
                    'account_id' => $acctRef,
                    'account_name' => $acctInfo['name'],
                    'account_code' => $acctInfo['code'],
                    'account_type' => $acctInfo['type'],
                    'account_currency' => $acctInfo['currency'],
                );
            }

            if (empty($splits)) {
                continue;
            }

            $transactions[$trnId] = array(
                'id' => $trnId,
                'date_posted' => $datePosted,
                'enter_date' => $enterDate,
                'description' => $description,
                'currency' => $currency,
                'splits' => $splits,
            );
        }

        // Build statement objects, one per unique statement date
        $statements = array();
        foreach ($transactions as $trnId => $trn) {
            $stmtDate = $trn['date_posted'];
            $stmtKey = $stmtDate;

            if (!isset($statements[$stmtKey])) {
                $stmt = new statement();
                $stmt->bank = 'GnuCash';
                $stmt->account = $static_data['account'] ?? '';
                $stmt->currency = $trn['currency'];
                $stmt->startBalance = 0;
                $stmt->endBalance = 0;
                $stmt->timestamp = strtotime($stmtDate);
                $stmt->number = '';
                $stmt->sequence = '';
                $stmt->statementId = 'gnucash-' . $stmtDate;
                $stmt->acctid = '';
                $stmt->fitid = '';
                $stmt->intu_bid = '';
                $stmt->bankid = '';
                $statements[$stmtKey] = $stmt;
            }

            $stmt = $statements[$stmtKey];

            // Build the transaction row from splits
            $trz = new stdClass();
            $primarySplit = $trn['splits'][0];

            // --- Double-entry amount / direction resolution ---
            // Sum all positive splits (credits = money in) and all negative
            // splits (debits = money out). For a balanced transaction the
            // absolute totals should match. Order of splits is NOT guaranteed,
            // so we never rely on the first split being the bank account split.
            $totalCredits = 0.0;
            $totalDebits = 0.0;
            $bankSplitIdx = null;
            $bankAccountName = $static_data['account'] ?? '';
            $bankAccountCode = $static_data['account_code'] ?? '';

            foreach ($trn['splits'] as $i => $split) {
                $v = $split['value'];
                if ($v > 0) {
                    $totalCredits += $v;
                } elseif ($v < 0) {
                    $totalDebits += abs($v);
                }
                // Identify the split that references the bank account being
                // imported (matched by name or code from static_data).
                if ($bankSplitIdx === null && $bankAccountName !== '') {
                    if ($split['account_name'] === $bankAccountName
                        || ($bankAccountCode !== '' && $split['account_code'] === $bankAccountCode)) {
                        $bankSplitIdx = $i;
                    }
                }
            }

            // Prefer the bank-account split's value (it directly tells us
            // money in/out for the account being imported). Fall back to the
            // larger of credit/debit sums when no bank account was selected
            // or no matching split was found.
            if ($bankSplitIdx !== null) {
                $bankValue = $trn['splits'][$bankSplitIdx]['value'];
                $trz->transactionDC = ($bankValue < 0) ? 'D' : 'C';
                $trz->transactionAmount = abs($bankValue);
                $primarySplit = $trn['splits'][$bankSplitIdx];
            } else {
                if ($totalCredits >= $totalDebits) {
                    $trz->transactionDC = 'C';
                    $trz->transactionAmount = $totalCredits;
                } else {
                    $trz->transactionDC = 'D';
                    $trz->transactionAmount = $totalDebits;
                }
            }

            // Sanity check: debits and credits should balance. If they don't,
            // flag it in the memo so the reviewer can investigate.
            $balanceDiff = abs($totalCredits - $totalDebits);
            $balanceTolerance = 0.01; // rounding tolerance
            $unbalanced = $balanceDiff > $balanceTolerance;

            // Timestamps
            $trz->entryTimestamp = $trn['enter_date'] ?: $trn['date_posted'];
            $trz->valueTimestamp = $trn['date_posted'];

            // Memo: use description as primary, append split memos
            $memoParts = array();
            if ($trn['description'] !== '') {
                $memoParts[] = $trn['description'];
            }
            $splitMemos = array();
            foreach ($trn['splits'] as $split) {
                if ($split['memo'] !== '') {
                    $splitMemos[] = $split['memo'];
                }
            }
            if (!empty($splitMemos)) {
                $memoParts[] = implode('; ', $splitMemos);
            }
            if ($unbalanced) {
                $memoParts[] = sprintf('UNBALANCED: credits=%.2f debits=%.2f diff=%.2f', $totalCredits, $totalDebits, $balanceDiff);
            }
            $trz->memo = implode(' | ', $memoParts);

            // Account: use the bank-account split's account if identifiable,
            // otherwise the primary (first) split's account.
            $trz->account = $primarySplit['account_name'];
            $trz->accountName = $primarySplit['account_name'];
            $trz->accountCode = $primarySplit['account_code'];

            // Transaction code/description
            $trz->transactionCode = $trnId;
            $trz->transactionCodeDesc = $trn['description'];
            $trz->fitid = $trnId;

            // Title
            $trz->transactionTitle = $trn['description'];
            $trz->transactionTitle1 = $trn['description'];
            $trz->transactionTitle2 = $primarySplit['account_name'];
            $trz->transactionTitle3 = $primarySplit['account_code'];

            // Currency
            $trz->currency = $trn['currency'];

            // Status
            $trz->status = 0;
            $trz->fa_trans_type = 0;
            $trz->fa_trans_no = 0;

            // Check number (not typically available in QXF)
            $trz->checknumber = '';

            // --- Split-level detail for GC staging (bi_gc_splits) ---
            // One row per split, preserved for JE generation and mapping.
            // GST flag is a UI concern, not stored here.
            $trz->total_lines = count($trn['splits']);
            $trz->gc_splits = array();
            $lineNo = 0;
            foreach ($trn['splits'] as $splitIdx => $split) {
                $lineNo++;
                $splitValue = $split['value'];
                $trz->gc_splits[] = array(
                    'line_no' => $lineNo,
                    'gc_account_code' => $split['account_code'],
                    'gc_account_name' => $split['account_name'],
                    'split_amount' => abs($splitValue),
                    'split_dc' => ($splitValue < 0) ? 'D' : 'C',
                    'split_memo' => $split['memo'],
                    'is_bank_split' => ($bankSplitIdx !== null && $splitIdx === $bankSplitIdx) ? 1 : 0,
                );
            }

            $stmt->addTransaction($trz);
        }

        return array_values($statements);
    }
}
