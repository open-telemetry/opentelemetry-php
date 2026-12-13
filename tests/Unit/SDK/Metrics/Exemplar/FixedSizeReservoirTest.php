<?php

declare(strict_types=1);

namespace OpenTelemetry\Tests\Unit\SDK\Metrics\Exemplar;

use OpenTelemetry\Context\Context;
use OpenTelemetry\SDK\Common\Attribute\Attributes;
use OpenTelemetry\SDK\Metrics\Data\Exemplar;
use OpenTelemetry\SDK\Metrics\Exemplar\FixedSizeReservoir;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FixedSizeReservoir::class)]
final class FixedSizeReservoirTest extends TestCase
{
    public function test_reservoir_returns_exemplars(): void
    {
        $reservoir = new FixedSizeReservoir(4);
        $reservoir->offer(0, 5, Attributes::create([]), Context::getRoot(), 7);

        $this->assertEquals([
            0 => [
                new Exemplar(0, 5, 7, Attributes::create([]), null, null),
            ],
        ], Exemplar::groupByIndex($reservoir->collect([0 => Attributes::create([])])));
    }

    public function test_reservoir_fills_empty_slots_before_sampling(): void
    {
        $reservoir = new FixedSizeReservoir(4);
        $reservoir->offer(0, 5, Attributes::create([]), Context::getRoot(), 7);
        $reservoir->offer(0, 6, Attributes::create([]), Context::getRoot(), 8);

        $this->assertEquals([
            0 => [
                new Exemplar(0, 5, 7, Attributes::create([]), null, null),
                new Exemplar(0, 6, 8, Attributes::create([]), null, null),
            ],
        ], Exemplar::groupByIndex($reservoir->collect([0 => Attributes::create([])])));
    }

    public function test_reservoir_keeps_series_apart(): void
    {
        $reservoir = new FixedSizeReservoir();
        $reservoir->offer(0, 5, Attributes::create([]), Context::getRoot(), 7);
        for ($i = 0; $i < 100; $i++) {
            $reservoir->offer(1, $i, Attributes::create([]), Context::getRoot(), 8);
        }

        $exemplars = Exemplar::groupByIndex($reservoir->collect([0 => Attributes::create([]), 1 => Attributes::create([])]));

        $this->assertEquals([new Exemplar(0, 5, 7, Attributes::create([]), null, null)], $exemplars[0]);
        $this->assertCount(1, $exemplars[1]);
    }

    /**
     * @see https://github.com/open-telemetry/opentelemetry-specification/blob/v1.63.0/specification/metrics/sdk.md#simplefixedsizeexemplarreservoir
     */
    public function test_reservoir_defaults_to_one_exemplar_per_series(): void
    {
        $reservoir = new FixedSizeReservoir();
        for ($i = 0; $i < 10; $i++) {
            $reservoir->offer(0, $i, Attributes::create([]), Context::getRoot(), $i);
        }

        $this->assertCount(1, $reservoir->collect([0 => Attributes::create([])]));
    }

    public function test_collect_resets_reservoir(): void
    {
        $reservoir = new FixedSizeReservoir();
        $reservoir->offer(0, 5, Attributes::create([]), Context::getRoot(), 7);
        $reservoir->collect([0 => Attributes::create([])]);
        $reservoir->offer(0, 6, Attributes::create([]), Context::getRoot(), 8);

        $this->assertEquals([
            0 => [
                new Exemplar(0, 6, 8, Attributes::create([]), null, null),
            ],
        ], Exemplar::groupByIndex($reservoir->collect([0 => Attributes::create([])])));
    }
}
