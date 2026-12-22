<?php

namespace Fleetbase\FleetOps\Support;

use Fleetbase\FleetOps\Models\ServiceRate;
use Fleetbase\Models\Setting;
use PhpUnitsOfMeasure\PhysicalQuantity\Length;

/**
 * An organization's maximum weight and maximum length, width and height for one package. The weight limit is for orders
 * that have no quoted service rate with its own; the size limits always apply. An order with a package over a limit is refused.
 */
class MaxOrderWeight
{
    public const PREFIX = 'fleet-ops.max-order-weight.';

    public const UNITS = ['g', 'kg', 'lb', 'oz'];

    public const DIMENSION_UNITS = ['mm', 'cm', 'm', 'in', 'ft'];

    public const SIZES = ['length', 'width', 'height'];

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
        $positive = fn ($value) => is_numeric($value) && $value > 0 ? (float) $value : null;
        $unit     = $settings['unit'] ?? 'kg';
        $dimUnit  = $settings['dimensions_unit'] ?? 'cm';

        return [
            'value'           => $positive($settings['value'] ?? null),
            'unit'            => in_array($unit, static::UNITS, true) ? $unit : 'kg',
            'length'          => $positive($settings['length'] ?? null),
            'width'           => $positive($settings['width'] ?? null),
            'height'          => $positive($settings['height'] ?? null),
            'dimensions_unit' => in_array($dimUnit, static::DIMENSION_UNITS, true) ? $dimUnit : 'cm',
        ];
    }

    /** Why a package over a size limit refuses the order, naming the first such package; null when none is over. */
    public static function overDimensionsMessage(array $settings, $entities): ?string
    {
        $settings = static::normalize($settings);

        foreach (collect($entities)->values() as $i => $entity) {
            foreach (static::SIZES as $size) {
                $value = (float) data_get($entity, $size);
                $max   = $settings[$size];
                if (!$max || $value <= 0) {
                    continue;
                }
                $unit = data_get($entity, 'dimensions_unit') ?: 'cm';
                try {
                    $over = (new Length($value, $unit))->toUnit('cm') > (new Length($max, $settings['dimensions_unit']))->toUnit('cm');
                } catch (\Throwable $e) {
                    $over = false; // an unknown unit can't be compared
                }
                if ($over) {
                    return sprintf('Package %d (%s %s %s) is over the %s %s maximum %s, so the order can not be accepted.', $i + 1, $size, $value + 0, $unit, $max + 0, $settings['dimensions_unit'], $size);
                }
            }
        }

        return null;
    }

    /**
     * Why an order or quote with these packages can not be accepted, or null. The quoted service rate's own
     * maximum weight is used when there is one, else the organization's; the size limits are the organization's.
     */
    public static function message($entities, ?ServiceRate $quotedRate = null): ?string
    {
        $settings = ($company = session('company')) ? static::get($company) : [];
        $rate     = $quotedRate ?? static::rateFrom($settings);

        return $rate?->overMaxWeightMessage($entities) ?? static::overDimensionsMessage($settings, $entities);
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
