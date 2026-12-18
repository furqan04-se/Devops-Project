<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Ml\FeatureSchema;
use App\Records\RecordRepository;
use PHPUnit\Framework\TestCase;

final class RecordRepositoryTest extends TestCase
{
    private RecordRepository $repo;

    protected function setUp(): void
    {
        $this->repo = new RecordRepository(__DIR__ . '/../../data/records.csv');
    }

    public function testCatalogIsBalancedSampleOf200(): void
    {
        self::assertSame(200, $this->repo->paginate()['total']);
        self::assertSame(100, $this->repo->paginate(satisfaction: 'satisfied')['total']);
        self::assertSame(100, $this->repo->paginate(satisfaction: 'neutral or dissatisfied')['total']);
    }

    public function testPaginationIsClamped(): void
    {
        $page = $this->repo->paginate(500, 10);
        self::assertSame(100, $page['limit']);
        self::assertCount(100, $page['items']);
        self::assertSame(10, $page['offset']);
    }

    public function testFindReturnsAllModelFeaturesWithTypes(): void
    {
        $record = $this->repo->find(70172);
        self::assertNotNull($record);
        self::assertSame(FeatureSchema::FEATURES, array_keys($record['features']));
        self::assertSame([], FeatureSchema::validate($record['features']));
        self::assertSame(13, $record['features']['Age']);
        self::assertNull($this->repo->find(-1));
    }
}
