<?php

/** @BABOK RTM: ARCH-009 / BR-009 / FR-009 / UAT-001*/
namespace Ksfraser\FaBankImport\Controllers;

use Ksfraser\Application\Container;
use Ksfraser\FaBankImport\Services\TransactionViewService;

use Ksfraser\FaBankImport\Commands\ProcessTransactionCommand;
use Ksfraser\FaBankImport\Middleware\AuthMiddleware;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcJournalPostingRequestDTO;
use Ksfraser\FaBankImport\Import\Services\Posting\DTOs\GcSplitRow;
use Ksfraser\FaBankImport\Import\Services\Posting\GcJournalPostingService;
use Ksfraser\FaBankImport\Repositories\Interfaces\IGcSplitRepository;
use DateTimeImmutable;


/**
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 
 */
class BankImportController_MVC
{
    private $container;
    private $transactions = [];

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function __construct()
    {
        $this->container = Container::getInstance();
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function index(): void
    {
        /* Original code replaced by new MVC structure
        $transactions = $this->getAllTransactions();
        foreach ($transactions as $transaction) {
            $this->displayTransaction($transaction);
        }
        */
        
        // Load transactions using service
        $this->transactions = $this->loadTransactions();
        
        // Display transactions using view service
        foreach ($this->transactions as $transaction) {
            $viewService = $this->container->getTransactionViewService($transaction);
            echo $viewService->display();
        }
    }

    /**
     * Load pending transactions from the database.
     *
     * @return array
     * @BABOK FR-PROC-001 | BR-PROC-001 | UAT-PROC-001
     */
    private function loadTransactions(): array
    {
        // Get transactions from database
        $result = db_query("SELECT * FROM bi_transactions WHERE status = ?", ['pending']);
        return $this->fetchRows($result);
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function processTransaction(int $transactionId, string $type): void
    {
        $transaction = $this->findTransaction($transactionId);

        if (!$transaction) {
            throw new \InvalidArgumentException("Transaction not found: $transactionId");
        }

        $transactionObj = $this->container
            ->getTransactionTypeFactory()
            ->createTransactionType($type, $transaction);

        $transactionObj->processTransaction();
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    private function findTransaction(int $id): ?array
    {
        $result = db_query("SELECT * FROM bi_transactions WHERE id = ?", [$id]);
        return $this->fetchRows($result)[0] ?? null;
    }

    /**
     * db_query() answers with a FA result resource at runtime (truthy,
     * rows fetched through db_fetch_assoc()); test doubles may answer
     * with a plain array of rows. Normalise both to an array of rows.
     *
     * @param mixed $result db_query() result.
     * @return array Rows of the result set.
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
     */
    private function fetchRows($result): array
    {
        if (is_array($result)) {
            return $result;
        }
        if ($result === false || $result === null) {
            return [];
        }
        $rows = [];
        while (($row = db_fetch_assoc($result)) !== false) {
            $rows[] = $row;
        }
        return $rows;
    }
}

/**
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 */
class BankImportController extends AbstractController
{
    private $container;

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function __construct($container = null)
    {
        parent::__construct();
        $this->container = $container !== null
            ? $container
            : Container::getInstance();
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    protected function initializeMiddleware(): void
    {
        $this->pipeline->pipe(new AuthMiddleware());
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function index(): void
    {
        $transactionService = $this->container->getTransactionService();
        $transactions = $transactionService->getPendingTransactions();
        
        $this->render('transactions/list', [
            'transactions' => $transactions
        ]);
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function process(): void
    {
        $command = $this->request->getTransactionCommand();
        
        if (!$command) {
            $this->redirect($_SERVER['PHP_SELF']);
            return;
        }

        // Handle GC journal actions
        if (isset($command['type']) && $command['type'] === 'UseGcValues') {
            $this->handleUseGcValues($command['id']);
            return;
        }

        if (isset($command['type']) && $command['type'] === 'EditGcMapping') {
            $this->handleEditGcMapping($command['id']);
            return;
        }

        if (isset($command['type']) && $command['type'] === 'SaveGcMapping') {
            $this->handleSaveGcMapping($command['id']);
            return;
        }

        try {
            $processCommand = new ProcessTransactionCommand(
                $command['id'],
                $command['type'],
                $_SESSION['user_id'] ?? null
            );

            $this->container->getCommandBus()->dispatch($processCommand);
            $this->redirect($_SERVER['PHP_SELF'] . '?success=1');
        } catch (\Throwable $e) {
            $this->render('transactions/list', [
                'transactions' => $this->container->getTransactionService()->getPendingTransactions(),
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Handle "Use GC Values" action: post the GC transaction as a journal entry.
     *
     * @param int $transactionId
     * @return void
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function handleUseGcValues(int $transactionId): void
    {
        $transaction = $this->findTransaction($transactionId);
        if (!$transaction) {
            $this->render('transactions/list', [
                'transactions' => $this->container->getTransactionService()->getPendingTransactions(),
                'error' => "Transaction not found: $transactionId"
            ]);
            return;
        }

        $gcSplitRepo = $this->container->getGcSplitRepository();
        $splits = $gcSplitRepo->findSplitsByTransactionCode($transaction['transactionCode'] ?? '');

        $dtoSplits = [];
        foreach ($splits as $split) {
            $dtoSplits[] = GcSplitRow::fromArray($split);
        }

        $request = new GcJournalPostingRequestDTO(
            (int) $transaction['id'],
            strval($transaction['transactionCode'] ?? ''),
            (float) $transaction['amount'],
            'APPROVED',
            $_SESSION['user_id'] ?? 'system',
            new DateTimeImmutable('now'),
            $dtoSplits,
            false, // gstFlag - UI concern, default off
            'GC journal import'
        );

        $postingService = $this->container->getGcJournalPostingService();
        $result = $postingService->postGcJournal($request);

        $transactions = $this->container->getTransactionService()->getPendingTransactions();

        if ($result->isSuccessful()) {
            $this->render('transactions/list', [
                'transactions' => $transactions,
                'success' => "GC journal posted: {$result->jeLineCount} lines for transaction {$transaction['transactionCode']}"
            ]);
        } elseif ($result->hasUnmapped()) {
            $this->render('transactions/list', [
                'transactions' => $transactions,
                'error' => "Cannot post: " . count($result->unmappedSplitIds) . " split(s) lack an FA GL account mapping. Edit the mapping first."
            ]);
        } else {
            $this->render('transactions/list', [
                'transactions' => $transactions,
                'error' => "GC journal posting failed: " . $result->errorMessage
            ]);
        }
    }

    /**
     * Handle "Edit GC Mapping" action: refresh the page showing the GC split
     * mapping table so the user can resolve unmapped splits.
     *
     * @param int $transactionId
     * @return void
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function handleEditGcMapping(int $transactionId): void
    {
        // The mapping table is already rendered inline by BiLineItemView.
        // This action just refreshes the page so the user sees the split rows.
        $transactions = $this->container->getTransactionService()->getPendingTransactions();
        $this->render('transactions/list', [
            'transactions' => $transactions,
            'info' => "Edit the FA GL account for any UNMAPPED splits, then click 'Save Mapping'."
        ]);
    }

    /**
     * Handle "Save GC Mapping" action: persist the user-selected FA GL account
     * mappings for a GC transaction's splits to bi_gc_account_mapping.
     *
     * POST data: gc_mapping[$transactionId][$splitId] => fa_gl_account_code
     *
     * @param int $transactionId
     * @return void
     * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
     */
    private function handleSaveGcMapping(int $transactionId): void
    {
        $transaction = $this->findTransaction($transactionId);
        if (!$transaction) {
            $this->render('transactions/list', [
                'transactions' => $this->container->getTransactionService()->getPendingTransactions(),
                'error' => "Transaction not found: $transactionId"
            ]);
            return;
        }

        $gcSplitRepo = $this->container->getGcSplitRepository();
        $splits = $gcSplitRepo->findSplitsByTransactionCode($transaction['transactionCode'] ?? '');

        $saved = 0;
        $mappingData = $_POST['gc_mapping'][$transactionId] ?? [];

        foreach ($splits as $split) {
            $splitId = $split['gc_split_id'];
            $faGlAccount = $mappingData[$splitId] ?? null;
            $gcAccountCode = $split['gc_account_code'] ?? '';

            if ($faGlAccount !== null && $faGlAccount !== '') {
                $gcSplitRepo->saveGcAccountMapping(
                    $gcAccountCode,
                    $faGlAccount,
                    false, // autoMatched - user manually selected
                    null   // descriptionMatch
                );
                $saved++;
            }
        }

        $transactions = $this->container->getTransactionService()->getPendingTransactions();

        if ($saved > 0) {
            $this->render('transactions/list', [
                'transactions' => $transactions,
                'success' => "Saved {$saved} GC account mapping(s) for transaction {$transaction['transactionCode']}."
            ]);
        } else {
            $this->render('transactions/list', [
                'transactions' => $transactions,
                'info' => "No mappings were saved for transaction {$transaction['transactionCode']}."
            ]);
        }
    }
}
