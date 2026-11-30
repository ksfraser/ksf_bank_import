<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Coverage\Models;

require_once __DIR__ . '/Support/models_db_stubs.php';
require_once dirname(__DIR__, 4) . '/src/Ksfraser/FaBankImport/Models/ThirdPartyTransaction.php';

use Models\AbstractThirdPartyTransaction;
use PHPUnit\Framework\TestCase;

/**
 * @BABOK FR-IMP-008 | BR-IMP-001 | UAT-IMP-001
 */
final class ThirdPartyTransactionTest extends TestCase
{
    private function makeTransaction(): AbstractThirdPartyTransaction
    {
        return new class ('custom_table') extends AbstractThirdPartyTransaction {
            public function addCustomerFromTransaction($transactionId) {}
            public function addVendorFromTransaction($transactionId) {}
            public function processSupplierTransaction($transactionId) {}
            public function processCustomerTransaction($transactionId) {}
            public function processBankTransfer($transactionId) {}
            public function toggleDebitCredit($transactionId) {}

            public function callGetById($id)
            {
                return $this->getTransactionById($id);
            }
        };
    }

    public function testGetAllTransactionsQueriesTheConfiguredTable(): void
    {
        $transaction = $this->makeTransaction();

        $this->assertSame('models-result', $transaction->getAllTransactions());
        $this->assertSame('SELECT * FROM custom_table', $GLOBALS['models_last_query'][0]);
    }

    public function testUnsetTransactionUpdatesStatus(): void
    {
        $transaction = $this->makeTransaction();
        $transaction->unsetTransaction(42);

        $this->assertSame(
            "UPDATE custom_table SET status = 'unset' WHERE id = ?",
            $GLOBALS['models_last_query'][0]
        );
        $this->assertSame([42], $GLOBALS['models_last_query'][1]);
    }

    public function testGetTransactionByIdReturnsResult(): void
    {
        $transaction = $this->makeTransaction();

        $this->assertSame('models-result', $transaction->callGetById(7));
        $this->assertSame('SELECT * FROM custom_table WHERE id = ?', $GLOBALS['models_last_query'][0]);
    }
}
