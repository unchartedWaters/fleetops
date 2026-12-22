<?php

namespace Fleetbase\FleetOps\Support;

use Fleetbase\FleetOps\Models\ServiceRate;
use Fleetbase\Models\Setting;

/**
 * An organization's maximum weight for one package, for orders that have no quoted service rate to carry
 * its own limit. A package over it is left out of the order, and an order of only such packages is refused.
 */
class MaxOrderWeight
{
    public const PREFIX = 'fleet-ops.max-order-weight.';

    public const UNITS = ['g', 'kg', 'lb', 'oz'];

    public static function get(string $companyUuid): array
    {
        $stored = Setting::where('key', static::PREFIX . $companyUuid)->value('value');

        return static::normalize(is_array($stored) ? $stored : []);
    }

    public static function save(string $companyUuid, array $settings): array
    {
        $settings = static::normalize($settings);
        Setting::configure(static::PREFIX . $companyUuid, $settings);

        return $settings;
    }

    public static function normalize(array $settings): array
    {
        $value = $settings['value'] ?? null;
        $unit  = $settings['unit'] ?? 'kg';

        return [
            'value' => is_numeric($value) && $value > 0 ? (float) $value : null,
            'unit'  => in_array($unit, static::UNITS, true) ? $unit : 'kg',
        ];
    }

    /** A throwaway rate (never saved) that holds the limit so orders reuse the rate's package checks. */
    public static function rateFrom(array $settings): ?ServiceRate
    {
        $settings = static::normalize($settings);

        return $settings['value'] === null ? null : new ServiceRate(['max_weight' => $settings['value'], 'weight_limit_unit' => $settings['unit']]);
    }

    public static function rate(?string $companyUuid = null): ?ServiceRate
    {
        $companyUuid ??= session('company');

        return $companyUuid ? static::rateFrom(static::get($companyUuid)) : null;
    }
}
