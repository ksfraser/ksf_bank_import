<?php

declare(strict_types=1);

/**
 * Exercises the protected FA-facing helpers of StatementReconcileController
 * with a controllable db_query/db_fetch pair.
 */

define('TB_PREF', '0_');

$GLOBALS['__clean_rows'] = [
    'transactions' => [
        ['fa_trans_type' => 41, 'fa_trans_no' => 1, 'description' => 'ok', 'date' => '2020-01-02', 'amount' => 10.5, 'type' => 'debit'],
        ['fa_trans_type' => 41, 'fa_trans_no' => 2, 'description' => 'bad', 'date' => 'not-a-date', 'amount' => 1, 'type' => 'debit'],
    ],
    'balance' => [
        ['ending_reconcile_balance' => 123.45],
    ],
    'accounts' => [
        ['id' => 1, 'bank_account_name' => 'Chequing'],
        ['id' => 2, 'bank_account_name' => 'Savings'],
    ],
];

if (!function_exists('db_escape')) {
    function db_escape($value)
    {
        return "'" . addslashes((string) $value) . "'";
    }
}

if (!function_exists('db_query')) {
    function db_query($sql, $error = null)
    {
        $GLOBALS['__clean_last_sql'] = (string) $sql;
        return 'clean-result';
    }
}

if (!function_exists('db_fetch')) {
    function db_fetch($result)
    {
        $sql = (string) ($GLOBALS['__clean_last_sql'] ?? '');

        if (strpos($sql, 'bank_trans') !== false) {
            $key = 'transactions';
        } elseif (strpos($sql, 'ending_reconcile_balance') !== false) {
            $key = 'balance';
        } elseif (strpos($sql, 'bank_account_name') !== false) {
            $key = 'accounts';
        } else {
            return false;
        }

        $positionKey = '__clean_pos_' . $key;
        $position = (int) ($GLOBALS[$positionKey] ?? 0);
        $rows = $GLOBALS['__clean_rows'][$key] ?? [];
        if ($position >= count($rows)) {
            $GLOBALS[$positionKey] = 0;
            return false;
        }

        $GLOBALS[$positionKey] = $position + 1;

        return $rows[$position];
    }
}

require KSF_COVERAGE_ROOT . '/vendor/autoload.php';

use Ksfraser\FaBankImport\StatementReconcile\Application\BankAccountMatchService;
use Ksfraser\FaBankImport\StatementReconcile\Application\ReconcileView;
use Ksfraser\FaBankImport\StatementReconcile\Application\StatementReconcileController;
use Ksfraser\FaBankImport\StatementReconcile\Domain\Entity\ReconciliationSession;
use Ksfraser\FaBankImport\StatementReconcile\Domain\Entity\StatementOcr;
use Ksfraser\FaBankImport\StatementReconcile\Domain\Repository\ReconciliationSessionRepositoryInterface;
use Ksfraser\FaBankImport\StatementReconcile\Domain\Repository\StatementOcrRepositoryInterface;
use Ksfraser\FaBankImport\StatementReconcile\Domain\Service\ReconciliationCommitServiceInterface;
use Ksfraser\FaBankImport\StatementReconcile\Domain\ValueObject\StatementMetadata;

final class CleanOcrRepo implements StatementOcrRepositoryInterface
{
    public function save(StatementOcr $entity): int { return 1; }
    public function findById(int $id): ?StatementOcr { return null; }
    public function findByAccountIdentifier(string $accountIdentifier): array { return []; }
}

final class CleanSessionRepo implements ReconciliationSessionRepositoryInterface
{
    public function save(ReconciliationSession $session): int { return 1; }
    public function findById(int $id): ?ReconciliationSession { return null; }
    public function findLatestByStatementOcrId(int $statementOcrId): ?ReconciliationSession { return null; }
    public function approve(int $sessionId, int $userId): void {}
}

final class CleanCommitService implements ReconciliationCommitServiceInterface
{
    public function commit(
        int $sessionId,
        int $userId,
        int $bankAccountId,
        string $statementEndDate,
        float $closingBalance
    ): void {}
}

final class CleanPendingStore implements \Ksfraser\FaBankImport\StatementReconcile\Application\PendingSessionStoreInterface
{
    public function store(array $data): void {}
    public function load(): ?array { return null; }
    public function clear(): void {}
}

final class CleanController extends StatementReconcileController
{
    public function callLoadTransactions(StatementOcr $ocr, int $id): array
    {
        return $this->loadBankTransactions($ocr, $id);
    }

    public function callLoadBalance(int $id): ?float
    {
        return $this->loadBankAccountEndingBalance($id);
    }

    public function callLoadAccounts(): array
    {
        return $this->loadAllFaBankAccounts();
    }

    public function callBuildOcr(string $path): StatementOcr
    {
        return $this->buildStatementOcr($path);
    }
}

$config = [
    'ollama_base_url' => 'http://127.0.0.1:11434',
    'ollama_ocr_model' => 'glm-ocr',
    'ollama_extraction_model' => 'gemma4',
];

$controller = new CleanController(
    new ReconcileView(),
    new CleanOcrRepo(),
    new CleanSessionRepo(),
    new CleanCommitService(),
    new BankAccountMatchService([]),
    $config,
    new CleanPendingStore()
);

$metadata = new StatementMetadata(
    null,
    new \DateTimeImmutable('2020-01-01'),
    new \DateTimeImmutable('2020-01-31'),
    '0',
    '0'
);

$reflection = new \ReflectionClass(StatementOcr::class);
$ocr = $reflection->newInstanceWithoutConstructor();
$metadataProperty = new \ReflectionProperty(StatementOcr::class, 'metadata');
$metadataProperty->setAccessible(true);
$metadataProperty->setValue($ocr, $metadata);

$transactions = $controller->callLoadTransactions($ocr, 5);

$nullBalance = $controller->callLoadBalance(5);
$GLOBALS['__clean_rows']['balance'] = [['ending_reconcile_balance' => null]];
$GLOBALS['__clean_pos_balance'] = 0;
$emptyBalance = $controller->callLoadBalance(5);
$GLOBALS['__clean_rows']['balance'] = [];
$GLOBALS['__clean_pos_balance'] = 0;
$missingBalance = $controller->callLoadBalance(5);

$accounts = $controller->callLoadAccounts();

$tmp = tempnam(sys_get_temp_dir(), 'clean_pdf_');
file_put_contents($tmp, 'not a pdf');
try {
    $controller->callBuildOcr($tmp);
} catch (\Throwable $e) {
    // Reaching the parser is the point; the fake file is expected to fail.
}
@unlink($tmp);

echo json_encode([
    'transaction_count' => count($transactions),
    'null_balance' => $nullBalance,
    'empty_balance' => $emptyBalance,
    'missing_balance' => $missingBalance,
    'account_count' => count($accounts),
]) . "\n";
