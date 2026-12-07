<?php

namespace Ksfraser\FaBankImport;

use Ksfraser\FaBankImport\Factories\TransactionTypeFactory;
use Ksfraser\FaBankImport\Services\TransactionViewService;
use Ksfraser\FaBankImport\Services\TransactionService;
use Ksfraser\FaBankImport\Repositories\TransactionRepository;
use Ksfraser\FaBankImport\Repositories\GcSplitRepository;
use Ksfraser\FaBankImport\Repositories\DuplicateTransactionRepository;
use Ksfraser\FaBankImport\Repositories\Interfaces\IGcSplitRepository;
use Ksfraser\FaBankImport\Repositories\Interfaces\IDuplicateTransactionRepository;
use Ksfraser\FaBankImport\Views\HtmlTransactionView;
use Ksfraser\FaBankImport\Services\SimpleCommandBus;
use Ksfraser\FaBankImport\Services\EventDispatcher;
use Ksfraser\FaBankImport\Commands\ProcessTransactionCommand;
use Ksfraser\FaBankImport\Handlers\ProcessTransactionCommandHandler;
use Ksfraser\FaBankImport\Services\PerformanceMonitor;
use Ksfraser\FaBankImport\Services\MetricsAggregator;
use Ksfraser\FaBankImport\Controllers\AdminController;
use Ksfraser\FaBankImport\Controllers\BankImportController;
use Ksfraser\FaBankImport\Config\Config;
use Ksfraser\FaBankImport\Database\TransactionQueryBuilder;
use Ksfraser\FaBankImport\Import\Services\Posting\GcJournalPostingService;
use Ksfraser\FaBankImport\Import\Services\Posting\Interfaces\IGcJournalPostingService;
use ksfraser\CommonDb\Adapter\FaDbAdapter;
use ksfraser\CommonDb\Contract\DbConnectionInterface;

/**
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001

 */
class Container
{
    private static $instance = null;
    private $services = [];
    private $config;

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    private function __construct()
    {
        $this->config = Config::getInstance();
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getTransactionRepository(): TransactionRepository
    {
        return $this->services[TransactionRepository::class]
            ?? $this->services[TransactionRepository::class] = new TransactionRepository(
                new TransactionQueryBuilder()
            );
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getTransactionTypeFactory(): TransactionTypeFactory
    {
        return $this->services[TransactionTypeFactory::class] 
            ?? $this->services[TransactionTypeFactory::class] = new TransactionTypeFactory();
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getTransactionService(): TransactionService
    {
        return $this->services[TransactionService::class] 
            ?? $this->services[TransactionService::class] = new TransactionService(
                $this->getTransactionRepository(),
                $this->getTransactionTypeFactory()
            );
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getTransactionViewService(array $transactionData): TransactionViewService
    {
        $factory = $this->getTransactionTypeFactory();
        $transaction = $factory->createTransactionType($transactionData['transactionDC'], $transactionData);
        $view = new HtmlTransactionView($transaction);
        
        return new TransactionViewService($transaction, $view);
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getCommandBus(): SimpleCommandBus
    {
        if (!isset($this->services[SimpleCommandBus::class])) {
            $commandBus = new SimpleCommandBus();
            $commandBus->register(
                ProcessTransactionCommand::class,
                $this->getProcessTransactionCommandHandler()
            );
            $this->services[SimpleCommandBus::class] = $commandBus;
        }
        return $this->services[SimpleCommandBus::class];
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getEventDispatcher(): EventDispatcher
    {
        return $this->services[EventDispatcher::class] 
            ?? $this->services[EventDispatcher::class] = new EventDispatcher();
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getProcessTransactionCommandHandler(): ProcessTransactionCommandHandler
    {
        return $this->services[ProcessTransactionCommandHandler::class] 
            ?? $this->services[ProcessTransactionCommandHandler::class] = new ProcessTransactionCommandHandler(
                $this->getTransactionService()
            );
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getPerformanceMonitor(): PerformanceMonitor
    {
        return $this->getSingletonService(PerformanceMonitor::class, function() {
            return PerformanceMonitor::getInstance();
        });
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getMetricsAggregator(): MetricsAggregator
    {
        return $this->getSingletonService(MetricsAggregator::class, function() {
            return new MetricsAggregator($this->config->get('logging.path'));
        });
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getAdminController(): AdminController
    {
        return $this->getSingletonService(AdminController::class, function() {
            return new AdminController();
        });
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    public function getBankImportController(): BankImportController
    {
        return $this->getSingletonService(BankImportController::class, function() {
            return new BankImportController();
        });
    }

    /** * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
*/
    public function getGcSplitRepository(): IGcSplitRepository
    {
        return $this->services[IGcSplitRepository::class]
            ?? $this->services[IGcSplitRepository::class] = new GcSplitRepository();
    }

    /** * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
 * @BABOK FR-IMP-001, FR-IMP-002 | BR-IMP-001 | UAT-IMP-001
*/
    public function getGcJournalPostingService(): IGcJournalPostingService
    {
        return $this->services[IGcJournalPostingService::class]
            ?? $this->services[IGcJournalPostingService::class] = new GcJournalPostingService(
                $this->getGcSplitRepository(),
                $this->getDuplicateTransactionRepository(),
                new FaDbAdapter(),
                new \Psr\Log\NullLogger()
            );
    }

    /** * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
 * @BABOK FR-IMP-004 | BR-IMP-002 | UAT-IMP-003
*/
    public function getDuplicateTransactionRepository(): IDuplicateTransactionRepository
    {
        return $this->services[IDuplicateTransactionRepository::class]
            ?? $this->services[IDuplicateTransactionRepository::class] = new DuplicateTransactionRepository();
    }

    /** * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
 * @BABOK FR-PROC-001, FR-PROC-002 | BR-PROC-001 | UAT-PROC-001
*/
    private function getSingletonService(string $class, callable $factory)
    {
        if (!isset($this->services[$class])) {
            $this->services[$class] = $factory();
        }
        return $this->services[$class];
    }
}