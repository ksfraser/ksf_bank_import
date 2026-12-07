<?php
require_once 'parser.php';
require_once 'includes/banking.php';
require_once 'includes/gnucash_qxf_parser.php';

$qxf = '<?xml version="1.0" encoding="utf-8"?>
<gnc-v2 xmlns:gnc="http://www.gnucash.org/XML/gnc"
        xmlns:act="http://www.gnucash.org/XML/act"
        xmlns:cmdty="http://www.gnucash.org/XML/cmdty"
        xmlns:trn="http://www.gnucash.org/XML/trn"
        xmlns:sp="http://www.gnucash.org/XML/sp"
        xmlns:ts="http://www.gnucash.org/XML/ts"
        xmlns:comm="http://www.gnucash.org/XML/comm"
        xmlns:slot="http://www.gnucash.org/XML/slot">
  <gnc:account version="2.0.0">
    <act:id type="guid">acct-001</act:id>
    <act:name>Test Bank Account</act:name>
  </gnc:account>
  <gnc:transaction version="2.0.0">
    <trn:id type="guid">txn-001</trn:id>
    <trn:date-posted><ts:date>2024-01-15</ts:date></trn:date-posted>
    <trn:enter-date><ts:date>2024-01-15</ts:date></trn:enter-date>
    <trn:description>Test Transaction</trn:description>
    <trn:currency><cmdty:space>ISO4217</cmdty:space><cmdty:id>CAD</cmdty:id></trn:currency>
    <trn:splits>
      <trn:split>
        <sp:id type="guid">split-001</sp:id>
        <sp:name>Test split</sp:name>
        <sp:reconciled-date/>
        <sp:value><comm:num>10000</comm:num><comm:den>100</comm:den></sp:value>
        <sp:quantity><comm:num>10000</comm:num><comm:den>100</comm:den></sp:quantity>
        <sp:account><act:id type="guid">acct-001</act:id></sp:account>
      </trn:split>
    </trn:splits>
  </gnc:transaction>
</gnc-v2>';

$parser = new gnucash_qxf_parser();
$statements = $parser->parse($qxf);
echo "Statements found: " . count($statements) . "\n";
foreach ($statements as $smt) {
    echo "  Statement ID: " . $smt->statementId . "\n";
    echo "  Transactions: " . count($smt->transactions) . "\n";
    foreach ($smt->transactions as $t) {
        echo "    DC: " . $t->transactionDC . ", Amount: " . $t->transactionAmount . ", Memo: " . $t->memo . ", Account: " . $t->account . "\n";
    }
}