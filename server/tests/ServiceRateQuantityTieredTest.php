<?php

use Fleetbase\FleetOps\Models\ServiceRate;
use Fleetbase\FleetOps\Models\ServiceRateFee;

function fleetopsQuantityTieredRate(array $bands): ServiceRate
{
    $rate = new ServiceRate(['rate_calculation_method' => 'quantity_tiered', 'base_fee' => 0, 'currency' => 'USD']);
    $rate->setRelation('rateFees', collect(array_map(fn ($band) => new ServiceRateFee($band), $bands)));

    return $rate;
}

test('flat bands charge the fee of the band the quantity is in, as per drop-off does', function () {
    $rate = fleetopsQuantityTieredRate([
        ['min' => 1, 'max' => 3, 'unit' => 'waypoint', 'fee' => 1200],
        ['min' => 4, 'max' => 6, 'unit' => 'waypoint', 'fee' => 2000],
    ]);

    expect($rate->quantityTierTotal(2))->toBe(1200)
        ->and($rate->quantityTierTotal(5))->toBe(2000)
        ->and($rate->quantityTierTotal(9))->toBe(2000)
        ->and($rate->quantityTierTotal(0))->toBe(0);
});

test('a per drop-off band adds its fee for each drop-off above the bands before it', function () {
    $rate = fleetopsQuantityTieredRate([
        ['min' => 1, 'max' => 3, 'unit' => 'waypoint', 'fee' => 1200],
        ['min' => 4, 'max' => null, 'unit' => 'per_waypoint', 'fee' => 400],
    ]);

    expect($rate->quantityTierTotal(3))->toBe(1200)
        ->and($rate->quantityTierTotal(4))->toBe(1600)
        ->and($rate->quantityTierTotal(5))->toBe(2000)
        ->and($rate->quantityTierTotal(10))->toBe(4000);
});

test('a per drop-off band with a maximum stops adding at the maximum', function () {
    $rate = fleetopsQuantityTieredRate([
        ['min' => 1, 'max' => 2, 'unit' => 'per_waypoint', 'fee' => 500],
        ['min' => 3, 'max' => null, 'unit' => 'waypoint', 'fee' => 2500],
    ]);

    expect($rate->quantityTierTotal(2))->toBe(1000)
        ->and($rate->quantityTierTotal(7))->toBe(2500);
});

test('a quantity tiered rate prices a preliminary quote from its bands', function () {
    $rate = fleetopsQuantityTieredRate([
        ['min' => 1, 'max' => 3, 'unit' => 'waypoint', 'fee' => 1200],
        ['min' => 4, 'max' => null, 'unit' => 'per_waypoint', 'fee' => 400],
    ]);
    $rate->base_fee = 500;

    [$subTotal, $lines] = $rate->quoteFromPreliminaryData([], ['a', 'b', 'c', 'd', 'e']);

    expect($rate->isQuantityTiered())->toBeTrue()
        ->and($subTotal)->toBe(2500)
        ->and($lines->pluck('details')->all())->toBe(['Base Fee', 'Service Fee']);
});
