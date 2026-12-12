<?php

use Fleetbase\FleetOps\Models\ServiceRate;

test('a registered calculation method is valid on a service rate', function () {
    ServiceRate::registerCalculationMethod('test_valid_method', fn () => []);

    expect(ServiceRate::calculationMethods())
        ->toContain('per_meter', 'algo', 'test_valid_method')
        ->and(array_unique(ServiceRate::calculationMethods()))->toHaveCount(count(ServiceRate::calculationMethods()));
});

test('a registered calculator prices a preliminary quote and sees the request', function () {
    $seen = null;
    ServiceRate::registerCalculationMethod('test_priced_method', function (ServiceRate $rate, array $context) use (&$seen) {
        $seen = $context;

        return [['details' => 'Tier 2', 'amount' => 750, 'code' => 'TIER']];
    });

    $rate = new ServiceRate(['rate_calculation_method' => 'test_priced_method', 'base_fee' => 500, 'currency' => 'USD']);

    [$subTotal, $lines] = $rate->quoteFromPreliminaryData([], ['pickup', 'dropoff'], 12000, 900);

    expect($subTotal)->toBe(1250)
        ->and($lines->pluck('details')->all())->toBe(['Base Fee', 'Tier 2'])
        ->and($lines->last()['amount'])->toBe(750)
        ->and($lines->last()['code'])->toBe('TIER')
        ->and($seen['total_distance'])->toBe(12000)
        ->and($seen['total_time'])->toBe(900)
        ->and($seen['payload'])->toBeNull();
});

test('a method nobody registered still prices only the base fee', function () {
    $rate = new ServiceRate(['rate_calculation_method' => 'test_unregistered_method', 'base_fee' => 500, 'currency' => 'USD']);

    [$subTotal, $lines] = $rate->quoteFromPreliminaryData([], ['pickup', 'dropoff']);

    expect($subTotal)->toBe(500)->and($lines)->toHaveCount(1);
});

test('a registered calculator does not change a built-in method', function () {
    ServiceRate::registerCalculationMethod('test_other_method', fn () => [['details' => 'Extra', 'amount' => 999]]);

    $rate = new ServiceRate(['rate_calculation_method' => 'algo', 'algorithm' => '100', 'base_fee' => 0, 'currency' => 'USD']);

    [$subTotal] = $rate->quoteFromPreliminaryData([], ['pickup', 'dropoff']);

    expect($subTotal)->toBe(100);
});
