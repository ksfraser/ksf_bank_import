<?php

declare(strict_types=1);

namespace Ksfraser\FaBankImport\Tests\Unit\Coverage\Services;

use PHPUnit\Framework\TestCase;
use Ksfraser\FaBankImport\Application\Partner\KeywordExtractor;
use Ksfraser\FaBankImport\Application\Partner\Keyword;
use Ksfraser\FaBankImport\Application\Partner\PartnerDataService;
use Ksfraser\FaBankImport\Application\Partner\PartnerDataServiceInterface;
use Ksfraser\FaBankImport\Application\Partner\PartnerSearchService;
use Ksfraser\FaBankImport\Application\Partner\ScoringEngine;
use Ksfraser\FaBankImport\Application\Partner\TrainingService;
use Ksfraser\FaBankImport\Contracts\PartnerRepository;
use Ksfraser\FaBankImport\Domain\ValueObjects\PartnerData;
use Ksfraser\FaBankImport\Entity\PartnerEntity;
use Ksfraser\FaBankImport\Entity\PartnerMatchResult;
use Ksfraser\FaBankImport\Entity\PartnerType;
use Ksfraser\FaBankImport\Repository\PartnerDataRepositoryInterface;

class ApplicationPartnerTest extends TestCase
{
    public function testKeywordExtractorBranches(): void
    {
        $extractor = new KeywordExtractor();

        $this->assertSame(array(), $extractor->extract('   '));
        $this->assertSame(array('E-Transfer', 'ACME'), array_column($extractor->extract('E-Transfer ACME'), 'word'));
        $this->assertSame(array('ACME', 'Widget'), array_column($extractor->extract('ACME, the Widget! (x)'), 'word'));
        $this->assertContains('Bank Transfer', array_column($extractor->extract('Bank Transfer ACME'), 'word'));
        $this->assertContains('Credit Card', $extractor->knownPhrases());
        $this->assertContains('the', $extractor->stopwords());
    }

    public function testScoringEngineBranches(): void
    {
        $engine = new ScoringEngine();

        $this->assertSame(100.0, $engine->calculateSubstringScore('ACME Corp', 'acme'));
        $this->assertSame(0.0, $engine->calculateSubstringScore('Other', 'acme'));
        $this->assertSame(10.0, $engine->calculateKeywordScore(
            array(new Keyword('a'), new Keyword('b')),
            array(new Keyword('b'), new Keyword('c')))
        );
        $this->assertSame(80.0, $engine->calculateAccountScore('1', array('1')));
        $this->assertSame(0.0, $engine->calculateAccountScore('2', array('1')));
        $this->assertSame(1.0, $engine->calculateOccurrenceMultiplier(0));
        $this->assertSame(0.5, $engine->calculateOccurrenceMultiplier(4));
        $this->assertSame(1.0, $engine->calculateOccurrenceMultiplier(1));

        $now = new \DateTime('2026-01-01');
        $this->assertSame(1.0, $engine->calculateRecencyMultiplier($now, $now));
        $this->assertSame(0.5, $engine->calculateRecencyMultiplier(new \DateTime('2025-01-01'), $now));

        $this->assertSame(1.2, $engine->calculateClusteringBonus('1', 0));
        $this->assertSame(1.1, $engine->calculateClusteringBonus('1', 2));
        $this->assertSame(0.0, $engine->calculateCombinedScore(array()));
        $this->assertSame(0.0, $engine->calculateCombinedScore(array('substring' => 0.0)));
        $this->assertSame(
            200.0,
            $engine->calculateCombinedScore(array('substring' => 100.0, 'keyword' => 20.0, 'account' => 80.0))
        );
    }

    public function testPartnerEntityAndMatchResult(): void
    {
        $ts = new \DateTime('2026-01-01');
        $entity = new PartnerEntity(7, 'ACME', PartnerType::SUPPLIER, 3, $ts);

        $this->assertSame(7, $entity->id());
        $this->assertSame('ACME', $entity->name());
        $this->assertSame(PartnerType::SUPPLIER, $entity->type());
        $this->assertSame(3, $entity->occurrenceCount());
        $this->assertSame($ts, $entity->lastMatchedTs());

        try {
            $entity->x = 1;
            $this->fail('Expected immutability error');
        } catch (\Error $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        $result = new PartnerMatchResult($entity, 2.0, array('substring' => 100.0, 'occurrence' => 2.0));
        $this->assertSame($entity, $result->partner());
        $this->assertSame(1.0, $result->confidence());
        $this->assertSame(200.0, $result->totalScore());
        $this->assertTrue($result->isAutoSelectable());

        $empty = new PartnerMatchResult($entity);
        $this->assertSame(0.0, $empty->totalScore());
        $this->assertFalse($empty->isAutoSelectable());
        $this->assertSame(0.0, (new PartnerMatchResult($entity, -1.0))->confidence());

        try {
            $result->x = 1;
            $this->fail('Expected immutability error');
        } catch (\Error $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }
    }

    public function testPartnerDataServiceGetSetAndValidation(): void
    {
        $repo = new PartnerRepositoryStub();
        $repo->byId[1] = new PartnerEntity(1, 'OLD', PartnerType::SUPPLIER, 2, new \DateTime('2025-01-01'));
        $service = new PartnerDataService($repo);

        $this->assertSame('OLD', $service->getPartnerData(1, PartnerType::SUPPLIER)->name());
        $this->assertNull($service->getPartnerData(99, PartnerType::SUPPLIER));

        try {
            $service->setPartnerData(1, PartnerType::SUPPLIER, '   ');
            $this->fail('Expected invalid argument');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('cannot be empty', $e->getMessage());
        }

        $service->setPartnerData(1, PartnerType::SUPPLIER, 'OLD');
        $this->assertSame(0, $repo->updateCount);

        $service->setPartnerData(1, PartnerType::SUPPLIER, 'NEW');
        $this->assertSame(1, $repo->updateCount);
        $this->assertSame('NEW', $repo->lastUpdated->name());

        $service->setPartnerData(0, PartnerType::CUSTOMER, 'FRESH');
        $this->assertSame(1, $repo->createCount);
        $this->assertSame('FRESH', $repo->lastCreated->name());
        $this->assertSame(1, $repo->lastCreated->occurrenceCount());
    }

    public function testPartnerDataServiceAppendDeleteAndUpdates(): void
    {
        $repo = new PartnerRepositoryStub();
        $repo->byId[1] = new PartnerEntity(1, 'OLD', PartnerType::SUPPLIER, 2, new \DateTime('2025-01-01'));
        $repo->byId[2] = new PartnerEntity(2, str_repeat('A', 2000), PartnerType::SUPPLIER, 1, null);
        $service = new PartnerDataService($repo);

        $service->appendPartnerData(1, PartnerType::SUPPLIER, 'MORE');
        $this->assertSame("OLD\nMORE", $repo->lastUpdated->name());

        try {
            $service->appendPartnerData(2, PartnerType::SUPPLIER, 'MORE');
            $this->fail('Expected domain exception');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('exceeds maximum length', $e->getMessage());
        }

        $service->appendPartnerData(99, PartnerType::CUSTOMER, 'NEW');
        $this->assertSame('NEW', $repo->lastCreated->name());

        $repo->deleteResult = true;
        $this->assertTrue($service->deletePartnerData(1));
        $repo->deleteResult = false;
        $this->assertFalse($service->deletePartnerData(1));

        $repo->byId[3] = new PartnerEntity(3, 'COUNT', PartnerType::CUSTOMER, 2, null);
        $service->updateOccurrenceCount(3, PartnerType::CUSTOMER);
        $this->assertSame(3, $repo->lastUpdated->occurrenceCount());

        $service->updateOccurrenceCount(99, PartnerType::CUSTOMER);

        $service->updateLastMatchedTimestamp(3, PartnerType::CUSTOMER);
        $this->assertNotNull($repo->lastUpdated->lastMatchedTs());

        $before = $repo->updateCount;
        $service->updateLastMatchedTimestamp(99, PartnerType::CUSTOMER);
        $this->assertSame($before, $repo->updateCount);
    }

    public function testPartnerSearchServiceBranches(): void
    {
        $repo = new PartnerRepositoryStub();
        $repo->byType[PartnerType::SUPPLIER->value] = array(
            new PartnerEntity(1, 'ACME', PartnerType::SUPPLIER, 1, new \DateTime('-1 year')),
            new PartnerEntity(2, 'Beta', PartnerType::SUPPLIER, 0, null),
            new PartnerEntity(3, 'Gamma', PartnerType::SUPPLIER, 4, new \DateTime('-730 days')),
        );
        $service = new PartnerSearchService($repo, new KeywordExtractor(), new ScoringEngine(), new class implements PartnerDataRepositoryInterface {
            public function find(int $partnerId, int $partnerType, int $partnerDetailId, string $data): ?PartnerData { return null; }
            public function findByPartnerAndCategory(int $partnerId, int $partnerType, int $partnerDetailId, string $category): array { return []; }
            public function incrementCategoryOccurrence(int $partnerId, int $partnerType, int $partnerDetailId, string $keyword, string $category, int $increment = 1): bool { return true; }
            public function getTopCategoriesByPartner(int $partnerId, int $partnerType, int $limit = 10): array { return []; }
            public function findByPartner(int $partnerId, ?int $partnerType = null): array { return []; }
            public function findByKeyword(string $keyword, ?int $partnerType = null): array { return []; }
            public function searchByKeywords(array $keywords, ?int $partnerType = null, int $limit = 10): array { return []; }
            public function save(PartnerData $partnerData): bool { return true; }
            public function delete(int $partnerId, int $partnerType, int $partnerDetailId, string $data): bool { return true; }
            public function deleteByPartner(int $partnerId, ?int $partnerType = null): int { return 0; }
            public function incrementOccurrence(int $partnerId, int $partnerType, int $partnerDetailId, string $keyword, int $increment = 1): bool { return true; }
            public function count(?int $partnerType = null): int { return 0; }
            public function exists(int $partnerId, int $partnerType, int $partnerDetailId, string $data): bool { return false; }
            public function getTopKeywords(int $limit = 20, ?int $partnerType = null): array { return []; }
        });

        $this->assertSame(array(), $service->search('   ', PartnerType::SUPPLIER));

        $results = $service->search('ACME Beta Widget', PartnerType::SUPPLIER);
        $this->assertCount(3, $results);
        $this->assertSame(1, $results[0]->partner()->id());

        $limited = $service->search('ACME Beta Widget', PartnerType::SUPPLIER, 2);
        $this->assertCount(2, $limited);

        $this->assertNull($service->autoSelect('   ', PartnerType::SUPPLIER));
        $this->assertNull($service->autoSelect('Nobody', PartnerType::SUPPLIER));

        // A single-name match cannot clear the 75% auto-select threshold.
        $this->assertNull($service->autoSelect('ACME', PartnerType::SUPPLIER));

        $strongRepo = new PartnerRepositoryStub();
        $strongName = 'Alpha Bravo Charlie Delta Echo Foxtrot Golf Hotel India Juliett';
        $strongRepo->byType[PartnerType::SUPPLIER->value] = array(
            new PartnerEntity(5, $strongName, PartnerType::SUPPLIER, 1, new \DateTime()),
        );
        $strongService = new PartnerSearchService($strongRepo, new KeywordExtractor(), new ScoringEngine(), new class implements PartnerDataRepositoryInterface {
            public function find(int $partnerId, int $partnerType, int $partnerDetailId, string $data): ?PartnerData { return null; }
            public function findByPartnerAndCategory(int $partnerId, int $partnerType, int $partnerDetailId, string $category): array { return []; }
            public function incrementCategoryOccurrence(int $partnerId, int $partnerType, int $partnerDetailId, string $keyword, string $category, int $increment = 1): bool { return true; }
            public function getTopCategoriesByPartner(int $partnerId, int $partnerType, int $limit = 10): array { return []; }
            public function findByPartner(int $partnerId, ?int $partnerType = null): array { return []; }
            public function findByKeyword(string $keyword, ?int $partnerType = null): array { return []; }
            public function searchByKeywords(array $keywords, ?int $partnerType = null, int $limit = 10): array { return []; }
            public function save(PartnerData $partnerData): bool { return true; }
            public function delete(int $partnerId, int $partnerType, int $partnerDetailId, string $data): bool { return true; }
            public function deleteByPartner(int $partnerId, ?int $partnerType = null): int { return 0; }
            public function incrementOccurrence(int $partnerId, int $partnerType, int $partnerDetailId, string $keyword, int $increment = 1): bool { return true; }
            public function count(?int $partnerType = null): int { return 0; }
            public function exists(int $partnerId, int $partnerType, int $partnerDetailId, string $data): bool { return false; }
            public function getTopKeywords(int $limit = 20, ?int $partnerType = null): array { return []; }
        });
        $selected = $strongService->autoSelect($strongName, PartnerType::SUPPLIER);
        $this->assertNotNull($selected);
        $this->assertSame(5, $selected->partner()->id());
        $this->assertSame(2, $strongRepo->lastUpdated->occurrenceCount());
    }

    public function testTrainingServiceBranches(): void
    {
        $repo = new PartnerRepositoryStub();
        $repo->byType[PartnerType::SUPPLIER->value] = array(
            new PartnerEntity(1, 'ACME', PartnerType::SUPPLIER),
            new PartnerEntity(2, 'SKIP', PartnerType::SUPPLIER),
        );
        $repo->searchByPatternResults['ACME'] = array(new PartnerEntity(9, 'X', PartnerType::SUPPLIER));
        $repo->searchByPatternResults['SKIP'] = array();

        $data = $this->getMockBuilder(PartnerDataServiceInterface::class)->getMock();
        $data->expects($this->never())->method('updateOccurrenceCount');
        $data->expects($this->never())->method('updateLastMatchedTimestamp');

        $service = new TrainingService($repo, $data);
        $stats = $service->buildTrainingData(true);

        $this->assertSame(2, $stats['processed']);
        $this->assertSame(1, $stats['learned']);
        $this->assertSame(1, $stats['skipped']);

        $data2 = $this->getMockBuilder(PartnerDataServiceInterface::class)->getMock();
        $data2->expects($this->once())->method('updateOccurrenceCount')->with(1, PartnerType::SUPPLIER);
        $data2->expects($this->once())->method('updateLastMatchedTimestamp')->with(1, PartnerType::SUPPLIER);

        $service2 = new TrainingService($repo, $data2);
        $stats2 = $service2->buildTrainingData(false);
        $this->assertSame(1, $stats2['learned']);
    }
}

class PartnerRepositoryStub implements PartnerRepository
{
    public $byId = array();
    public $byType = array();
    public $searchByPatternResults = array();
    public $updateCount = 0;
    public $createCount = 0;
    public $deleteResult = false;
    public $lastUpdated;
    public $lastCreated;

    public function getById(int $id): ?PartnerEntity
    {
        return $this->byId[$id] ?? null;
    }

    public function getByName(string $name, PartnerType $type): ?PartnerEntity
    {
        foreach ($this->byId as $partner) {
            if ($partner->name() === $name && $partner->type() === $type) {
                return $partner;
            }
        }

        return null;
    }

    public function searchByPattern(string $pattern, ?PartnerType $type = null): array
    {
        return $this->searchByPatternResults[$pattern] ?? array();
    }

    public function getByType(PartnerType $type): array
    {
        return $this->byType[$type->value] ?? array();
    }

    public function create(PartnerEntity $partner): int
    {
        $this->createCount++;
        $this->lastCreated = $partner;

        return 100 + $this->createCount;
    }

    public function update(PartnerEntity $partner): void
    {
        $this->updateCount++;
        $this->lastUpdated = $partner;
    }

    public function delete(int $id): bool
    {
        return $this->deleteResult;
    }

    public function exists(int $id): bool
    {
        return isset($this->byId[$id]);
    }
}
