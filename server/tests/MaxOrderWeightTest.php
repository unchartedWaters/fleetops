<?php

use Fleetbase\FleetOps\Support\MaxOrderWeight;

test('no limit set means no rate to check against', function () {
    expect(MaxOrderWeight::rateFrom(['value' => null, 'unit' => 'kg']))->toBeNull();
    expect(MaxOrderWeight::rateFrom([]))->toBeNull();
});

test('the company limit leaves out only the packages over it, in any unit', function () {
    $rate     = MaxOrderWeight::rateFrom(['value' => 50, 'unit' => 'kg']);
    $entities = [['weight' => 5, 'weight_unit' => 'kg'], ['weight' => 120, 'weight_unit' => 'lb'], ['weight' => 40, 'weight_unit' => 'kg']];

    expect($rate->acceptedPackages($entities))->toHaveCount(2)
        ->and($rate->excludedPackages($entities)[0]['package'])->toBe(2)
        ->and($rate->rejectsAllPackages($entities))->toBeFalse()
        ->and($rate->rejectsAllPackages([['weight' => 60, 'weight_unit' => 'kg']]))->toBeTrue();
});

test('normalize keeps a positive number and a known unit only', function () {
    expect(MaxOrderWeight::normalize(['value' => '25.5', 'unit' => 'lb']))->toBe(['value' => 25.5, 'unit' => 'lb']);
    expect(MaxOrderWeight::normalize(['value' => -3, 'unit' => 'stone']))->toBe(['value' => null, 'unit' => 'kg']);
});
