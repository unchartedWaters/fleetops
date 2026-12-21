<?php

use Fleetbase\FleetOps\Models\ServiceRate;
use Fleetbase\FleetOps\Models\ServiceRateFee;

function fleetopsPerPackageRate(array $bands): ServiceRate
{
    $rate = new ServiceRate(['rate_calculation_method' => 'per_package', 'base_fee' => 0, 'currency' => 'USD']);
    $rate->setRelation('rateFees', collect(array_map(fn ($band) => new ServiceRateFee($band), $bands)));

    return $rate;
}

test('flat bands charge the fee of the band the quantity is in, as per drop-off does', function () {
    $rate = fleetopsPerPackageRate([
        ['min' => 1, 'max' => 3, 'unit' => 'waypoint', 'fee' => 1200],
        ['min' => 4, 'max' => 6, 'unit' => 'waypoint', 'fee' => 2000],
    ]);

    expect($rate->perPackageTotal(2))->toBe(1200)
        ->and($rate->perPackageTotal(5))->toBe(2000)
        ->and($rate->perPackageTotal(9))->toBe(2000)
        ->and($rate->perPackageTotal(0))->toBe(0);
});

test('a per drop-off band adds its fee for each drop-off above the bands before it', function () {
    $rate = fleetopsPerPackageRate([
        ['min' => 1, 'max' => 3, 'unit' => 'waypoint', 'fee' => 1200],
        ['min' => 4, 'max' => null, 'unit' => 'per_waypoint', 'fee' => 400],
    ]);

    expect($rate->perPackageTotal(3))->toBe(1200)
        ->and($rate->perPackageTotal(4))->toBe(1600)
        ->and($rate->perPackageTotal(5))->toBe(2000)
        ->and($rate->perPackageTotal(10))->toBe(4000);
});

test('a per drop-off band with a maximum stops adding at the maximum', function () {
    $rate = fleetopsPerPackageRate([
        ['min' => 1, 'max' => 2, 'unit' => 'per_waypoint', 'fee' => 500],
        ['min' => 3, 'max' => null, 'unit' => 'waypoint', 'fee' => 2500],
    ]);

    expect($rate->perPackageTotal(2))->toBe(1000)
        ->and($rate->perPackageTotal(7))->toBe(2500);
});

test('a per package rate prices a preliminary quote from its bands', function () {
    $rate = fleetopsPerPackageRate([
        ['min' => 1, 'max' => 3, 'unit' => 'waypoint', 'fee' => 1200],
        ['min' => 4, 'max' => null, 'unit' => 'per_waypoint', 'fee' => 400],
    ]);
    $rate->base_fee = 500;

    [$subTotal, $lines] = $rate->quoteFromPreliminaryData([[], [], [], [], []], ['pickup', 'dropoff']);

    expect($rate->isPerPackage())->toBeTrue()
        ->and($subTotal)->toBe(2500)
        ->and($lines->pluck('details')->all())->toBe(['Base Fee', 'Service Fee']);
});

function fleetopsLimitedPerPackageRate(array $attributes = []): ServiceRate
{
    $rate = fleetopsPerPackageRate([['min' => 1, 'max' => null, 'unit' => 'waypoint', 'fee' => 1200]]);
    $rate->fill(array_merge(['oversize_length' => 50, 'oversize_dimensions_unit' => 'cm', 'overweight' => 20, 'weight_limit_unit' => 'kg', 'oversize_fee' => 700, 'overweight_fee' => 300], $attributes));

    return $rate;
}

test('a rate without limits has no oversize packages', function () {
    $rate = fleetopsPerPackageRate([['min' => 1, 'max' => null, 'unit' => 'waypoint', 'fee' => 1200]]);

    expect($rate->oversizePackageCount([['length' => 999, 'dimensions_unit' => 'cm', 'weight' => 999, 'weight_unit' => 'kg']]))->toBe(0);
});

test('oversize counts packages over a size limit and overweight those over the weight limit, converting units', function () {
    $rate = fleetopsLimitedPerPackageRate();
    $packages = [
        ['length' => 24, 'dimensions_unit' => 'in'],  // 60.96 cm, over 50 cm
        ['length' => 10, 'dimensions_unit' => 'in'],  // 25.4 cm
        ['weight' => 30, 'weight_unit' => 'kg'],      // over 20 kg
        ['weight' => 40, 'weight_unit' => 'lb'],      // 18.1 kg
        ['length' => 80, 'dimensions_unit' => 'cm', 'weight' => 25, 'weight_unit' => 'kg'], // both
        [],                                           // no size given
    ];

    expect($rate->oversizePackageCount($packages))->toBe(2)
        ->and($rate->overweightPackageCount($packages))->toBe(2);
});

test('a per package quote adds the oversize and overweight fees separately', function () {
    $rate = fleetopsLimitedPerPackageRate();

    [$subTotal, $lines] = $rate->quoteFromPreliminaryData([['length' => 80, 'dimensions_unit' => 'cm'], ['weight' => 25, 'weight_unit' => 'kg'], ['length' => 80, 'dimensions_unit' => 'cm', 'weight' => 25, 'weight_unit' => 'kg'], ['length' => 10, 'dimensions_unit' => 'cm']], ['a']);

    // 4 packages: $12 + $4 = 1600; oversize on 2 packages = 1400; overweight on 2 packages = 600
    expect($subTotal)->toBe(1600 + 1400 + 600)
        ->and($lines->pluck('details')->all())->toContain('Oversize Fee', 'Overweight Fee');
});

test('a rate with only an overweight fee does not charge for size', function () {
    $rate = fleetopsLimitedPerPackageRate(['oversize_fee' => 0]);

    [$subTotal] = $rate->quoteFromPreliminaryData([['length' => 80, 'dimensions_unit' => 'cm'], ['weight' => 25, 'weight_unit' => 'kg']], ['a']);

    expect($subTotal)->toBe(1200 + 300);
});

test('a package over the maximum weight is excluded and the others are still priced', function () {
    $rate = fleetopsLimitedPerPackageRate(['max_weight' => 50]);
    $packages = [['weight' => 5, 'weight_unit' => 'kg'], ['weight' => 120, 'weight_unit' => 'lb'], [], ['weight' => 60, 'weight_unit' => 'kg']];

    expect($rate->acceptedPackages($packages))->toHaveCount(2)
        ->and(fleetopsLimitedPerPackageRate()->acceptedPackages($packages))->toHaveCount(4);

    [$subTotal, $lines] = $rate->quoteFromPreliminaryData($packages, ['a', 'b']);

    // 2 packages are accepted: $12; 2 are over 50 kg and listed at no charge
    expect($subTotal)->toBe(1200)
        ->and($lines->pluck('details')->all())->toContain('Package 2 (120 lb) is not accepted: over the 50 kg maximum weight', 'Package 4 (60 kg) is not accepted: over the 50 kg maximum weight')
        ->and($rate->excludedPackages($packages))->toBe([
            ['package' => 2, 'weight' => '120 lb', 'reason' => 'over the 50 kg maximum weight'],
            ['package' => 4, 'weight' => '60 kg', 'reason' => 'over the 50 kg maximum weight'],
        ]);
});
