<?php

use Fleetbase\FleetOps\Support\MaxOrderWeight;

test('no limit set means no rate to check against', function () {
    expect(MaxOrderWeight::rateFrom(['value' => null, 'unit' => 'kg']))->toBeNull();
    expect(MaxOrderWeight::rateFrom([]))->toBeNull();
});

test('the company limit finds any package over it, in any unit', function () {
    $rate = MaxOrderWeight::rateFrom(['value' => 50, 'unit' => 'kg']);

    expect($rate->overMaxWeightPackages([['weight' => 5, 'weight_unit' => 'kg'], ['weight' => 120, 'weight_unit' => 'lb'], ['weight' => 40, 'weight_unit' => 'kg']]))->toHaveCount(1)
        ->and($rate->overMaxWeightPackages([['weight' => 5, 'weight_unit' => 'kg'], ['weight' => 40, 'weight_unit' => 'kg']]))->toBe([]);
});

test('normalize keeps a positive number and a known unit only', function () {
    expect(MaxOrderWeight::normalize(['value' => '25.5', 'unit' => 'lb']))->toBe(['value' => 25.5, 'unit' => 'lb']);
    expect(MaxOrderWeight::normalize(['value' => -3, 'unit' => 'stone']))->toBe(['value' => null, 'unit' => 'kg']);
});

test('normalize keeps the dimension limits and their unit', function () {
    expect(MaxOrderWeight::normalize(['value' => 5, 'unit' => 'kg', 'length' => '120', 'width' => 0, 'height' => 'x', 'dimensions_unit' => 'in']))
        ->toBe(['value' => 5.0, 'unit' => 'kg', 'length' => 120.0, 'width' => null, 'height' => null, 'dimensions_unit' => 'in']);
    expect(MaxOrderWeight::normalize([])['dimensions_unit'])->toBe('cm');
});

test('a package over a dimension limit is named, in any unit', function () {
    $settings = ['length' => 100, 'width' => null, 'height' => 50, 'dimensions_unit' => 'cm'];
    $entities = [['length' => 90, 'dimensions_unit' => 'cm'], ['length' => 60, 'height' => 60, 'dimensions_unit' => 'cm'], ['length' => 50, 'dimensions_unit' => 'in']];

    expect(MaxOrderWeight::overDimensionsMessage($settings, $entities))->toBe('Package 2 (height 60 cm) is over the 50 cm maximum height, so the order can not be accepted.')
        ->and(MaxOrderWeight::overDimensionsMessage($settings, [$entities[2]]))->toBe('Package 1 (length 50 in) is over the 100 cm maximum length, so the order can not be accepted.')
        ->and(MaxOrderWeight::overDimensionsMessage($settings, [$entities[0], ['width' => 500, 'dimensions_unit' => 'cm']]))->toBeNull()
        ->and(MaxOrderWeight::overDimensionsMessage([], $entities))->toBeNull();
});
