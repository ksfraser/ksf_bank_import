<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\CliInfra\Support;

class FakeStatement extends \PDOStatement
{
    /** @var array<int,array<string,mixed>> */
    public $rows = [];

    /** @var mixed */
    public $columnValue = false;

    /** @var int */
    public $affectedRows = 0;

    /** @var bool */
    public $executeResult = true;

    /** @var callable|null */
    public $executeHandler;

    /** @var array<int,mixed> */
    public $executedParams = [];

    /** @var int */
    public $fetchMode = 0;

    public function __construct()
    {
    }

    #[\ReturnTypeWillChange]
    public function execute($params = null)
    {
        $this->executedParams = is_array($params) ? $params : [];

        if ($this->executeHandler !== null) {
            $result = call_user_func($this->executeHandler, $this, $params);

            if ($result instanceof \Throwable) {
                throw $result;
            }

            if ($result !== null) {
                $this->executeResult = (bool) $result;
            }
        }

        return $this->executeResult;
    }

    #[\ReturnTypeWillChange]
    public function fetch($mode = null, $cursorOrientation = \PDO::FETCH_ORI_NEXT, $cursorOffset = 0)
    {
        if (count($this->rows) === 0) {
            return false;
        }

        return array_shift($this->rows);
    }

    #[\ReturnTypeWillChange]
    public function fetchAll($mode = null, ...$args)
    {
        if ($mode !== null) {
            $this->fetchMode = $mode;
        }

        $rows = $this->rows;
        $this->rows = [];

        return $rows;
    }

    #[\ReturnTypeWillChange]
    public function fetchColumn($column = 0)
    {
        return $this->columnValue;
    }

    #[\ReturnTypeWillChange]
    public function rowCount()
    {
        return $this->affectedRows;
    }

    #[\ReturnTypeWillChange]
    public function closeCursor()
    {
        return true;
    }

    #[\ReturnTypeWillChange]
    public function setFetchMode($mode, ...$args)
    {
        $this->fetchMode = $mode;

        return true;
    }
}

class FakePdo extends \PDO
{
    /** @var array<int,string> */
    public $execCalls = [];

    /** @var array<int,string> */
    public $queryCalls = [];

    /** @var array<int,string> */
    public $prepareCalls = [];

    /** @var callable|null */
    public $execHandler;

    /** @var callable|null */
    public $queryHandler;

    /** @var callable|null */
    public $prepareHandler;

    /** @var mixed */
    public $execResult = 1;

    /** @var mixed */
    public $lastInsertIdValue = '0';

    /** @var int */
    public $beginCount = 0;

    /** @var int */
    public $commitCount = 0;

    /** @var int */
    public $rollBackCount = 0;

    /** @var array<int,array{0:int,1:mixed}> */
    public $attributeCalls = [];

    public function __construct()
    {
    }

    #[\ReturnTypeWillChange]
    public function exec($statement)
    {
        $this->execCalls[] = (string) $statement;

        if ($this->execHandler !== null) {
            $result = call_user_func($this->execHandler, (string) $statement);

            if ($result instanceof \Throwable) {
                throw $result;
            }

            if ($result !== null) {
                return $result;
            }
        }

        return $this->execResult;
    }

    #[\ReturnTypeWillChange]
    public function query($statement, $mode = null, ...$args)
    {
        $this->queryCalls[] = (string) $statement;

        if ($this->queryHandler !== null) {
            $result = call_user_func($this->queryHandler, (string) $statement);

            if ($result instanceof \Throwable) {
                throw $result;
            }

            if ($result !== null) {
                return $result;
            }
        }

        return new FakeStatement();
    }

    #[\ReturnTypeWillChange]
    public function prepare($statement, $options = [])
    {
        $this->prepareCalls[] = (string) $statement;

        if ($this->prepareHandler !== null) {
            $result = call_user_func($this->prepareHandler, (string) $statement, $options);

            if ($result instanceof \Throwable) {
                throw $result;
            }

            if ($result !== null) {
                return $result;
            }
        }

        return new FakeStatement();
    }

    #[\ReturnTypeWillChange]
    public function lastInsertId($name = null)
    {
        return $this->lastInsertIdValue;
    }

    #[\ReturnTypeWillChange]
    public function beginTransaction()
    {
        $this->beginCount++;

        return true;
    }

    #[\ReturnTypeWillChange]
    public function commit()
    {
        $this->commitCount++;

        return true;
    }

    #[\ReturnTypeWillChange]
    public function rollBack()
    {
        $this->rollBackCount++;

        return true;
    }

    #[\ReturnTypeWillChange]
    public function setAttribute($attribute, $value)
    {
        $this->attributeCalls[] = [$attribute, $value];

        return true;
    }
}

class FakeMigration implements \Ksfraser\FaBankImport\Infrastructure\Database\Migration
{
    /** @var string */
    private $name;

    /** @var array<int,string> */
    public $nameSequence = [];

    /** @var string */
    private $description;

    /** @var \Throwable|null */
    public $upError;

    /** @var \Throwable|null */
    public $downError;

    /** @var int */
    public $upCount = 0;

    /** @var int */
    public $downCount = 0;

    public function __construct(string $name = '20260101000000_fake', string $description = 'Fake migration')
    {
        $this->name = $name;
        $this->description = $description;
    }

    public function name(): string
    {
        if (count($this->nameSequence) > 0) {
            return (string) array_shift($this->nameSequence);
        }

        return $this->name;
    }

    public function description(): string
    {
        return $this->description;
    }

    public function up(\PDO $pdo): void
    {
        $this->upCount++;

        if ($this->upError !== null) {
            throw $this->upError;
        }
    }

    public function down(\PDO $pdo): void
    {
        $this->downCount++;

        if ($this->downError !== null) {
            throw $this->downError;
        }
    }
}

class FakeLegacyMigration implements \Ksfraser\FaBankImport\Migrations\MigrationInterface
{
    /** @var string */
    private $version;

    /** @var \Throwable|null */
    public $upError;

    /** @var \Throwable|null */
    public $downError;

    /** @var int */
    public $upCount = 0;

    /** @var int */
    public $downCount = 0;

    public function __construct(string $version = '20260101000000')
    {
        $this->version = $version;
    }

    public function getVersion(): string
    {
        return $this->version;
    }

    public function getDescription(): string
    {
        return 'Fake legacy migration';
    }

    public function up(\PDO $pdo): bool
    {
        $this->upCount++;

        if ($this->upError !== null) {
            throw $this->upError;
        }

        return true;
    }

    public function down(\PDO $pdo): bool
    {
        $this->downCount++;

        if ($this->downError !== null) {
            throw $this->downError;
        }

        return true;
    }
}
