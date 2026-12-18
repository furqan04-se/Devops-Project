<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Ml\FeatureSchema;
use App\Tests\Fixtures\Payloads;
use PHPUnit\Framework\TestCase;

final class FeatureSchemaTest extends TestCase
{
    public function testSchemaHas22Features(): void
    {
        self::assertCount(22, FeatureSchema::FEATURES);
    }

    public function testValidPayloadHasNoErrors(): void
    {
        self::assertSame([], FeatureSchema::validate(Payloads::valid()));
    }

    public function testMissingUnknownAndWrongTypesAreReported(): void
    {
        $payload = Payloads::valid();
        unset($payload['Age']);
        $payload['Class'] = 3;
        $payload['Seat comfort'] = 'five';
        $payload['Favourite colour'] = 'blue';

        self::assertSame([
            'Age' => 'missing',
            'Class' => 'must be a string',
            'Seat comfort' => 'must be a number',
            'Favourite colour' => 'unknown field',
        ], FeatureSchema::validate($payload));
    }
}
