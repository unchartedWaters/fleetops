import Component from '@glimmer/component';
import { inject as service } from '@ember/service';
import { action } from '@ember/object';

export default class ServiceRateFormComponent extends Component {
    @service orderConfigActions;
    @service serviceAreaActions;
    @service serviceRateActions;

    constructor() {
        super(...arguments);
        this.orderConfigActions.loadAll.perform();
        this.serviceAreaActions.loadAll.perform();
    }

    get serviceAreas() {
        return this.serviceAreaActions.serviceAreas ?? [];
    }

    get zones() {
        return Array.from(this.serviceAreas).flatMap((serviceArea) => serviceArea.zones?.toArray?.() ?? serviceArea.zones ?? []);
    }

    get geographyTypes() {
        return [
            { label: 'Service Area', value: 'service_area' },
            { label: 'Zone', value: 'zone' },
            { label: 'Fallback', value: 'fallback' },
        ];
    }

    @action selectOrderConfig(orderConfig) {
        this.args.resource.set('order_config', orderConfig);
        this.args.resource.set('order_config_uuid', orderConfig.id);
        this.args.resource.set('service_type', orderConfig.key);
    }

    @action selectRateCalculationMethod({ value: rateCalculationMethod }) {
        this.args.resource.set('rate_calculation_method', rateCalculationMethod);

        if (rateCalculationMethod === 'per_package') {
            // the base fee is the first tier, so start with no later tiers
            this.args.resource.resetPerDropFees();
            [...this.args.resource.rateFees].forEach((fee) => this.args.resource.removePerDropFee(fee));
        } else if (rateCalculationMethod === 'per_drop') {
            this.args.resource.resetPerDropFees();
        } else if (rateCalculationMethod === 'fixed_meter' || rateCalculationMethod === 'fixed_rate') {
            this.serviceRateActions.generateFixedRateFees(this.args.resource);
        } else if (rateCalculationMethod === 'multi_zone_distance' && !this.args.resource.rateFees.length) {
            this.args.resource.addMultiZoneDistanceRule();
            this.args.resource.addMultiZoneDistanceFallbackRule();
        }
    }

    get canAddPackageTier() {
        const tiers = this.args.resource.rateFees;

        return !tiers.length || Boolean(tiers[tiers.length - 1].max);
    }

    // Tiers are stored as ranges (min-max); the form edits them as quantities that follow the base quantity.
    @action reflowPackageTiers() {
        let start = (Number(this.args.resource.base_quantity) || 1) + 1;

        [...this.args.resource.rateFees]
            .sort((a, b) => a.min - b.min)
            .forEach((tier) => {
                const quantity = tier.max ? tier.max - tier.min + 1 : null;
                tier.set('min', start);
                tier.set('max', quantity ? start + quantity - 1 : null);
                start += quantity ?? 0;
            });
    }

    @action addPackageTier() {
        const tier = this.args.resource.addPerDropRateFee();
        tier.setProperties({ unit: 'per_waypoint', min: Number.MAX_SAFE_INTEGER, max: null });
        this.reflowPackageTiers();
    }

    @action setPackageTierQuantity(tier, { target }) {
        tier.set('max', target.value ? Number(tier.min) + Number(target.value) - 1 : null);
        this.reflowPackageTiers();
    }

    @action removePackageTier(tier) {
        this.args.resource.removePerDropFee(tier);
        this.reflowPackageTiers();
    }

    @action onMaxDistanceChange() {
        this.serviceRateActions.generateFixedRateFees(this.args.resource);
    }

    @action selectRuleGeographyType(rule, { value }) {
        rule.set('selected_geography_type', value);
        rule.set('zone', null);
        rule.set('zone_uuid', null);
        rule.set('service_area', null);
        rule.set('service_area_uuid', null);
        rule.set('is_fallback', value === 'fallback');
    }

    @action selectRuleServiceArea(rule, serviceArea) {
        rule.set('selected_geography_type', 'service_area');
        rule.set('service_area', serviceArea);
        rule.set('service_area_uuid', serviceArea?.id);
        rule.set('zone', null);
        rule.set('zone_uuid', null);
        rule.set('is_fallback', false);
    }

    @action selectRuleZone(rule, zone) {
        rule.set('selected_geography_type', 'zone');
        rule.set('zone', zone);
        rule.set('zone_uuid', zone?.id);
        rule.set('service_area', null);
        rule.set('service_area_uuid', null);
        rule.set('is_fallback', false);
    }

    @action setRuleFallback(rule, isFallback) {
        rule.set('is_fallback', Boolean(isFallback));
        if (isFallback) {
            rule.set('selected_geography_type', 'fallback');
            rule.set('zone', null);
            rule.set('zone_uuid', null);
            rule.set('service_area', null);
            rule.set('service_area_uuid', null);
        }
    }
}
