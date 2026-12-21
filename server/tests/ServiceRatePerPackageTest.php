<?php

use Fleetbase\FleetOps\Models\ServiceRate;
use Fleetbase\FleetOps\Models\ServiceRateFee;

// The base fee is the first tier and includes `base_quantity` packages; each later tier charges its fee for every
// package in it, up to its optional quantity (max - min + 1; empty is open-ended).
function fleetopsPerPackageRate(array $tiers, array $attributes = []): ServiceRate
{
    $rate = new ServiceRate(array_merge(['rate_calculation_method' => 'per_package', 'base_fee' => 1200, 'base_quantity' => 3, 'currency' => 'USD'], $attributes));
    $rate->setRelation('rateFees', collect(array_map(fn ($tier) => new ServiceRateFee($tier + ['unit' => 'per_waypoint']), $tiers)));

    return $rate;
}

test('the base fee includes its quantity and a later tier charges each package in it', function () {
    $rate = fleetopsPerPackageRate([['min' => 4, 'max' => null, 'fee' => 400]]);

    expect($rate->perPackageTotal(2))->toBe(0)
        ->and($rate->perPackageTotal(3))->toBe(0)
        ->and($rate->perPackageTotal(4))->toBe(400)
        ->and($rate->perPackageTotal(10))->toBe(2800);
});

test('a tier with a quantity stops there and the next tier takes over', function () {
    $rate = fleetopsPerPackageRate([
        ['min' => 4, 'max' => 5, 'fee' => 400],
        ['min' => 6, 'max' => null, 'fee' => 300],
    ]);

    expect($rate->perPackageTotal(5))->toBe(800)
        ->and($rate->perPackageTotal(6))->toBe(1100)
        ->and($rate->perPackageTotal(9))->toBe(2000);
});

test('without a tier after the base, packages beyond the base quantity cost nothing more', function () {
    expect(fleetopsPerPackageRate([])->perPackageTotal(9))->toBe(0);
});

test('a per package quote is the base fee plus the tiers', function () {
    $rate = fleetopsPerPackageRate([['min' => 4, 'max' => null, 'fee' => 400]]);

    [$subTotal, $lines] = $rate->quoteFromPreliminaryData([[], [], [], [], []], ['pickup', 'dropoff']);

    expect($rate->isPerPackage())->toBeTrue()
        ->and($subTotal)->toBe(1200 + 800)
        ->and($lines->pluck('details')->all())->toBe(['Base Fee', 'Additional Packages']);

    [$subTotal, $lines] = $rate->quoteFromPreliminaryData([[], []], ['pickup', 'dropoff']);

    expect($subTotal)->toBe(1200)
        ->and($lines->pluck('details')->all())->toBe(['Base Fee']);
});

function fleetopsLimitedPerPackageRate(array $attributes = []): ServiceRate
{
    $rate = fleetopsPerPackageRate([['min' => 4, 'max' => null, 'fee' => 400]]);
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

test('a per package rate prices the number of packages and supports one drop-off only', function () {
    $rate = fleetopsPerPackageRate([['min' => 4, 'max' => null, 'fee' => 400]]);

    expect($rate->quoteFromPreliminaryData([[], [], [], []], ['pickup', 'dropoff'])[0])->toBe(1600)
        ->and($rate->quoteFromPreliminaryData([], ['pickup', 'dropoff'])[0])->toBe(1200)
        ->and($rate->hasTooManyStops(2))->toBeFalse()
        ->and($rate->hasTooManyStops(3))->toBeTrue()
        ->and((new ServiceRate(['rate_calculation_method' => 'per_drop']))->hasTooManyStops(5))->toBeFalse();
});

test('a quote is rejected when every package is over the maximum weight', function () {
    $rate = fleetopsLimitedPerPackageRate(['max_weight' => 50]);

    expect($rate->rejectsAllPackages([['weight' => 60, 'weight_unit' => 'kg'], ['weight' => 120, 'weight_unit' => 'lb']]))->toBeTrue()
        ->and($rate->rejectsAllPackages([['weight' => 60, 'weight_unit' => 'kg'], ['weight' => 5, 'weight_unit' => 'kg']]))->toBeFalse()
        ->and($rate->rejectsAllPackages([]))->toBeFalse()
        ->and(fleetopsLimitedPerPackageRate()->rejectsAllPackages([['weight' => 999, 'weight_unit' => 'kg']]))->toBeFalse();
});
