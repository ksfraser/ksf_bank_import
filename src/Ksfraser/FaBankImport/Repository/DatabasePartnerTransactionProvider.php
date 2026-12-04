<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Repository;

use ksfraser\CommonDb\Adapter\FaDbAdapter;
use ksfraser\CommonDb\Contract\DbConnectionInterface;

/**
 * Reads settled transactions from the bank import table.
 *
 * The transaction row carries the partner identity in g_partner/g_option when
 * the transaction was created by this module. Older or manually matched rows
 * are resolved through FrontAccounting's get_trans_counterparty().
 *
 * @package Ksfraser\FaBankImport\Repository
 * @since   1.0.0
 * @BABOK FR-PROC-002 | FR-PROC-014 | BR-PROC-001 | UAT-PROC-001
 */
class DatabasePartnerTransactionProvider implements PartnerTransactionProviderInterface
{
    private const TYPE_SUPPLIER = 1;
    private const TYPE_CUSTOMER = 2;
    private const TYPE_QUICK_ENTRY = 3;
    private const TYPE_BANK_TRANSFER = 4;

    /** @var DbConnectionInterface */
    private $db;

    /** @var callable|null */
    private $counterpartyResolver;

    /**
     * @param DbConnectionInterface|null $db                   Database adapter
     * @param callable|null              $counterpartyResolver Optional resolver for testability
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function __construct(?DbConnectionInterface $db = null, ?callable $counterpartyResolver = null)
    {
        $this->db = $db ?? new FaDbAdapter();
        $this->counterpartyResolver = $counterpartyResolver;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function findPartnerTransactions(int $partnerId, ?int $partnerType = null): array
    {
        $rows = $this->fetchSettledRows();

        $transactions = [];
        foreach ($rows as $row) {
            $partner = $this->resolvePartner($row);

            if ($partner === null) {
                continue;
            }

            if ($partner['partner_id'] !== $partnerId) {
                continue;
            }

            if ($partnerType !== null && $partner['partner_type'] !== $partnerType) {
                continue;
            }

            $text = $this->buildText($row);
            if ($text === '') {
                continue;
            }

            $transactions[] = [
                'partner_id' => $partner['partner_id'],
                'partner_type' => $partner['partner_type'],
                'partner_detail_id' => $partner['partner_detail_id'],
                'text' => $text,
            ];
        }

        return $transactions;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function findPartnerAccountAssociations(): array
    {
        $associations = [];
        $seen = [];

        foreach ($this->fetchSettledRows() as $row) {
            $partner = $this->resolvePartner($row);
            if ($partner === null) {
                continue;
            }

            $account = trim((string) ($row['account'] ?? ''));
            if ($account === '') {
                continue;
            }

            $key = $partner['partner_id'] . ':' . $partner['partner_type'] . ':' .
                $partner['partner_detail_id'] . ':' . $account;

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $associations[] = [
                'partner_id' => $partner['partner_id'],
                'partner_type' => $partner['partner_type'],
                'partner_detail_id' => $partner['partner_detail_id'],
                'account' => $account,
            ];
        }

        return $associations;
    }

    /**
     * {@inheritdoc}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    public function countDistinctPartnersForAccount(string $accountNumber): int
    {
        $accountNumber = trim($accountNumber);
        if ($accountNumber === '') {
            return 0;
        }

        $partners = [];
        foreach ($this->fetchSettledRows('AND account = ?', [$accountNumber]) as $row) {
            $partner = $this->resolvePartner($row);
            if ($partner === null) {
                continue;
            }

            $key = $partner['partner_id'] . ':' . $partner['partner_type'] . ':' .
                $partner['partner_detail_id'];
            $partners[$key] = true;
        }

        return count($partners);
    }

    /**
     * Fetch settled transactions, optionally narrowed by an extra predicate.
     *
     * @param string $extraWhere SQL fragment beginning with AND
     * @param array  $params     Bound parameters for the fragment
     *
     * @return array<int,array<string,mixed>>
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function fetchSettledRows(string $extraWhere = '', array $params = []): array
    {
        $table = TB_PREF . 'bi_transactions';

        return $this->db->fetchAll(
            "SELECT * FROM `{$table}` " .
            "WHERE fa_trans_no > 0 AND fa_trans_type > 0 AND status = 1 " .
            ($extraWhere !== '' ? $extraWhere . ' ' : '') .
            "ORDER BY id",
            $params
        );
    }

    /**
     * Resolve the partner identity for a transaction row.
     *
     * @param array<string,mixed> $row Transaction row
     *
     * @return array{partner_id:int,partner_type:int,partner_detail_id:int}|null
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function resolvePartner(array $row): ?array
    {
        $code = strtoupper(trim((string) ($row['g_partner'] ?? '')));
        $option = (int) ($row['g_option'] ?? 0);

        if ($code === 'SP' && $option > 0) {
            return $this->partner($option, self::TYPE_SUPPLIER, -1);
        }

        if ($code === 'QE' && $option > 0) {
            return $this->partner($option, self::TYPE_QUICK_ENTRY, 0);
        }

        if ($code === 'BT' && $option > 0) {
            return $this->partner($option, self::TYPE_BANK_TRANSFER, 0);
        }

        $counterparty = $this->resolveFromCounterparty($row);
        if ($counterparty !== null) {
            return $counterparty;
        }

        if ($code === 'CU' && $option > 0) {
            return $this->partner($option, self::TYPE_CUSTOMER, 0);
        }

        return null;
    }

    /**
     * Resolve partner identity from the linked FA transaction.
     *
     * @param array<string,mixed> $row Transaction row
     *
     * @return array{partner_id:int,partner_type:int,partner_detail_id:int}|null
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function resolveFromCounterparty(array $row): ?array
    {
        $counterparty = $this->fetchCounterparty(
            (int) ($row['fa_trans_no'] ?? 0),
            (int) ($row['fa_trans_type'] ?? 0)
        );

        if (isset($counterparty['person_type'])
            || isset($counterparty['supplier_id'])
            || isset($counterparty['debtor_no'])
            || isset($counterparty['account_code'])
            || isset($counterparty['account'])
        ) {
            $counterparty = [$counterparty];
        }

        foreach ($counterparty as $entry) {
            $partner = $this->mapCounterpartyRow($entry, (int) ($row['fa_trans_type'] ?? 0));
            if ($partner !== null) {
                return $partner;
            }
        }

        return null;
    }

    /**
     * Fetch counterparty rows from FA, using the injected resolver when present.
     *
     * @param int $transNo   FA transaction number
     * @param int $transType FA transaction type
     *
     * @return array<mixed>
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function fetchCounterparty(int $transNo, int $transType): array
    {
        if ($this->counterpartyResolver === null) {
            return get_trans_counterparty($transNo, $transType);
        }

        $result = call_user_func($this->counterpartyResolver, $transNo, $transType);

        return is_array($result) ? $result : [];
    }

    /**
     * Map one counterparty row to a partner identity.
     *
     * @param array<string,mixed> $entry     Counterparty row
     * @param int                 $transType FA transaction type
     *
     * @return array{partner_id:int,partner_type:int,partner_detail_id:int}|null
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function mapCounterpartyRow(array $entry, int $transType): ?array
    {
        if (!empty($entry['supplier_id'])) {
            return $this->partner((int) $entry['supplier_id'], self::TYPE_SUPPLIER, -1);
        }

        if (!empty($entry['debtor_no'])) {
            return $this->partner(
                (int) $entry['debtor_no'],
                self::TYPE_CUSTOMER,
                (int) ($entry['branch_code'] ?? 0)
            );
        }

        if (!empty($entry['account_code'])) {
            return $this->partner((int) $entry['account_code'], self::TYPE_QUICK_ENTRY, 0);
        }

        $personType = strtolower(trim((string) ($entry['person_type'] ?? '')));
        $personTypeId = (int) ($entry['person_type_id'] ?? 0);

        if ($personTypeId > 0 && ($personType === 's' || $personType === 'supplier')) {
            return $this->partner($personTypeId, self::TYPE_SUPPLIER, -1);
        }

        if ($personTypeId > 0 && ($personType === 'c' || $personType === 'customer')) {
            return $this->partner(
                $personTypeId,
                self::TYPE_CUSTOMER,
                (int) ($entry['person_id'] ?? 0)
            );
        }

        if ($transType === self::TYPE_BANK_TRANSFER && !empty($entry['account'])) {
            return $this->partner((int) $entry['account'], self::TYPE_BANK_TRANSFER, 0);
        }

        return null;
    }

    /**
     * Build the keyword source text from the transaction row.
     *
     * @param array<string,mixed> $row Transaction row
     *
     * @return string
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function buildText(array $row): string
    {
        $parts = [];
        foreach (['account', 'accountName', 'transactionTitle', 'memo', 'merchant', 'category'] as $field) {
            $value = trim((string) ($row[$field] ?? ''));
            if ($value !== '') {
                $parts[] = $value;
            }
        }

        return implode(' ', $parts);
    }

    /**
     * @return array{partner_id:int,partner_type:int,partner_detail_id:int}
     * @BABOK FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function partner(int $partnerId, int $partnerType, int $partnerDetailId): array
    {
        return [
            'partner_id' => $partnerId,
            'partner_type' => $partnerType,
            'partner_detail_id' => $partnerDetailId,
        ];
    }
}
