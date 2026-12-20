<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Services\Repositories;

use Ksfraser\FaBankImport\Repository\DatabasePartnerTransactionProvider;
use ksfraser\CommonDb\Adapter\PdoDbAdapter;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the settled transaction provider used by keyword rebuilding.
 */
final class DatabasePartnerTransactionProviderTest extends TestCase
{
    /** @var PDO */
    private $pdo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE `' . TB_PREF . 'bi_transactions` (' .
            'id INTEGER PRIMARY KEY, ' .
            'account TEXT, accountName TEXT, transactionTitle TEXT, memo TEXT, ' .
            'merchant TEXT, category TEXT, fa_trans_no INTEGER, fa_trans_type INTEGER, ' .
            'status INTEGER, g_partner TEXT, g_option TEXT)'
        );
    }

    public function testMapsSettledRowsFromPartnerColumnsAndFiltersByPartner(): void
    {
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 1, 'fa_trans_type' => 22,
            'account' => 'Bank', 'accountName' => 'Chequing', 'transactionTitle' => 'ACME Supplies',
            'memo' => 'Invoice 1']);
        $this->insert(['g_partner' => 'QE', 'g_option' => '7', 'fa_trans_no' => 2, 'fa_trans_type' => 1,
            'transactionTitle' => 'Groceries']);
        $this->insert(['g_partner' => 'BT', 'g_option' => '7', 'fa_trans_no' => 3, 'fa_trans_type' => 4,
            'memo' => 'Transfer to savings']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '8', 'fa_trans_no' => 4, 'fa_trans_type' => 22,
            'memo' => 'Other partner']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 5, 'fa_trans_type' => 22,
            'status' => 0, 'memo' => 'Unsettled']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 0, 'fa_trans_type' => 22,
            'memo' => 'Unlinked']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 6, 'fa_trans_type' => 22]);

        $provider = $this->provider();

        $rows = $provider->findPartnerTransactions(7);

        $this->assertCount(3, $rows);
        $this->assertSame(1, $rows[0]['partner_type']);
        $this->assertSame(-1, $rows[0]['partner_detail_id']);
        $this->assertSame('Bank Chequing ACME Supplies Invoice 1', $rows[0]['text']);
        $this->assertSame(3, $rows[1]['partner_type']);
        $this->assertSame(4, $rows[2]['partner_type']);

        $supplierRows = $provider->findPartnerTransactions(7, 1);
        $this->assertCount(1, $supplierRows);
        $this->assertSame(1, $supplierRows[0]['partner_type']);
    }

    public function testMapsModernPersonCounterpartyRows(): void
    {
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 100, 'fa_trans_type' => 12,
            'memo' => 'Customer payment']);
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 101, 'fa_trans_type' => 22,
            'memo' => 'Supplier payment']);

        $provider = $this->provider(function (int $transNo): array {
            return $transNo === 100
                ? [['person_type' => 'C', 'person_type_id' => 9, 'person_id' => 4]]
                : [['person_type' => 'S', 'person_type_id' => 3]];
        });

        $customerRows = $provider->findPartnerTransactions(9, 2);
        $this->assertCount(1, $customerRows);
        $this->assertSame(4, $customerRows[0]['partner_detail_id']);

        $supplierRows = $provider->findPartnerTransactions(3, 1);
        $this->assertCount(1, $supplierRows);
        $this->assertSame(-1, $supplierRows[0]['partner_detail_id']);
    }

    public function testMapsLegacyCounterpartyKeysAndBankTransferAccounts(): void
    {
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 200, 'fa_trans_type' => 22,
            'memo' => 'Legacy supplier']);
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 201, 'fa_trans_type' => 12,
            'memo' => 'Legacy customer']);
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 202, 'fa_trans_type' => 1,
            'memo' => 'Legacy quick entry']);
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 203, 'fa_trans_type' => 4,
            'memo' => 'Legacy transfer']);

        $provider = $this->provider(function (int $transNo): array {
            switch ($transNo) {
                case 200:
                    return ['supplier_id' => 11];
                case 201:
                    return [['debtor_no' => 12, 'branch_code' => 5]];
                case 202:
                    return [['account_code' => '13']];
                default:
                    return [['account' => '1060']];
            }
        });

        $this->assertSame(11, $provider->findPartnerTransactions(11, 1)[0]['partner_id']);
        $this->assertSame(5, $provider->findPartnerTransactions(12, 2)[0]['partner_detail_id']);
        $this->assertSame(13, $provider->findPartnerTransactions(13, 3)[0]['partner_id']);
        $this->assertSame(1060, $provider->findPartnerTransactions(1060, 4)[0]['partner_id']);
    }

    public function testSkipsRowsWithoutResolvableCounterpartyOrText(): void
    {
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 300, 'fa_trans_type' => 1,
            'memo' => 'No counterparty']);
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 301, 'fa_trans_type' => 1,
            'memo' => 'Unknown person type']);

        $provider = $this->provider(function (int $transNo) {
            if ($transNo === 300) {
                return [];
            }

            return [['person_type' => 'X', 'person_type_id' => 1]];
        });

        $this->assertSame([], $provider->findPartnerTransactions(1));

        $nonArrayProvider = $this->provider(function (): string {
            return 'not-an-array';
        });

        $this->assertSame([], $nonArrayProvider->findPartnerTransactions(1));
    }

    public function testFallsBackToCustomerOptionWhenCounterpartyIsMissing(): void
    {
        $this->insert(['g_partner' => 'CU', 'g_option' => '5', 'fa_trans_no' => 350,
            'fa_trans_type' => 12, 'memo' => 'Customer without counterparty']);

        $provider = $this->provider(function (): array {
            return [];
        });

        $rows = $provider->findPartnerTransactions(5, 2);

        $this->assertCount(1, $rows);
        $this->assertSame(0, $rows[0]['partner_detail_id']);
    }

    public function testFindsDistinctPartnerAccountAssociations(): void
    {
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 1, 'fa_trans_type' => 22,
            'account' => '1234', 'memo' => 'First']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 2, 'fa_trans_type' => 22,
            'account' => '1234', 'memo' => 'Duplicate']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 3, 'fa_trans_type' => 22,
            'account' => '   ', 'memo' => 'Blank']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '8', 'fa_trans_no' => 4, 'fa_trans_type' => 22,
            'account' => '1234', 'memo' => 'Other']);
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 500, 'fa_trans_type' => 12,
            'account' => '5678', 'memo' => 'Customer']);
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 501, 'fa_trans_type' => 1,
            'account' => '9999', 'memo' => 'Unresolved']);

        $provider = $this->provider(function (int $transNo): array {
            return $transNo === 500
                ? [['person_type' => 'C', 'person_type_id' => 9]]
                : [];
        });

        $associations = $provider->findPartnerAccountAssociations();

        $this->assertCount(3, $associations);
        $this->assertSame(
            ['partner_id' => 7, 'partner_type' => 1, 'partner_detail_id' => -1, 'account' => '1234'],
            $associations[0]
        );
        $this->assertSame(
            ['partner_id' => 8, 'partner_type' => 1, 'partner_detail_id' => -1, 'account' => '1234'],
            $associations[1]
        );
        $this->assertSame(
            ['partner_id' => 9, 'partner_type' => 2, 'partner_detail_id' => 0, 'account' => '5678'],
            $associations[2]
        );
    }

    public function testCountsDistinctPartnerPatternsPerAccount(): void
    {
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 1, 'fa_trans_type' => 22,
            'account' => '1234', 'memo' => 'First']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 2, 'fa_trans_type' => 22,
            'account' => '1234', 'memo' => 'Duplicate']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '8', 'fa_trans_no' => 3, 'fa_trans_type' => 22,
            'account' => '1234', 'memo' => 'Other']);
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 500, 'fa_trans_type' => 12,
            'account' => '1234', 'memo' => 'Customer']);
        $this->insert(['g_partner' => 'SP', 'g_option' => '7', 'fa_trans_no' => 4, 'fa_trans_type' => 22,
            'account' => '5555', 'memo' => 'Single']);
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 501, 'fa_trans_type' => 1,
            'account' => '1234', 'memo' => 'Unresolved']);

        $provider = $this->provider(function (int $transNo): array {
            return $transNo === 500
                ? [['person_type' => 'C', 'person_type_id' => 9]]
                : [];
        });

        $this->assertSame(3, $provider->countDistinctPartnersForAccount('1234'));
        $this->assertSame(1, $provider->countDistinctPartnersForAccount('5555'));
        $this->assertSame(0, $provider->countDistinctPartnersForAccount('   '));
    }

    public function testUsesTheFrontAccountingCounterpartyResolverByDefault(): void
    {
        $this->insert(['g_partner' => 'ZZ', 'fa_trans_no' => 400, 'fa_trans_type' => 22,
            'memo' => 'Default resolver']);

        $provider = new DatabasePartnerTransactionProvider(new PdoDbAdapter($this->pdo));

        $rows = $provider->findPartnerTransactions(3, 1);

        $this->assertCount(1, $rows);
        $this->assertSame(-1, $rows[0]['partner_detail_id']);
    }

    /**
     * @param array<string,mixed> $values
     */
    private function insert(array $values): void
    {
        $row = array_merge([
            'account' => '',
            'accountName' => '',
            'transactionTitle' => '',
            'memo' => '',
            'merchant' => '',
            'category' => '',
            'fa_trans_no' => 0,
            'fa_trans_type' => 0,
            'status' => 1,
            'g_partner' => '',
            'g_option' => '',
        ], $values);

        $sql = 'INSERT INTO `' . TB_PREF . 'bi_transactions` ' .
            '(account, accountName, transactionTitle, memo, merchant, category, ' .
            'fa_trans_no, fa_trans_type, status, g_partner, g_option) ' .
            'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

        $this->pdo->prepare($sql)->execute([
            $row['account'],
            $row['accountName'],
            $row['transactionTitle'],
            $row['memo'],
            $row['merchant'],
            $row['category'],
            $row['fa_trans_no'],
            $row['fa_trans_type'],
            $row['status'],
            $row['g_partner'],
            $row['g_option'],
        ]);
    }

    /**
     * @param callable|null $resolver
     */
    private function provider(?callable $resolver = null): DatabasePartnerTransactionProvider
    {
        return new DatabasePartnerTransactionProvider(new PdoDbAdapter($this->pdo), $resolver);
    }
}
