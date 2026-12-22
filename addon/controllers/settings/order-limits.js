import Controller from '@ember/controller';
import { tracked } from '@glimmer/tracking';
import { inject as service } from '@ember/service';
import { task } from 'ember-concurrency';

/**
 * The organization's maximum weight, length, width and height for one package. The weight limit is for
 * orders without a quoted service rate (a rate's own maximum weight wins). A package over a limit refuses the order.
 */
export default class SettingsOrderLimitsController extends Controller {
    @service fetch;
    @service notifications;
    @service intl;
    @tracked maxWeight = '';
    @tracked unit = 'kg';
    @tracked length = '';
    @tracked width = '';
    @tracked height = '';
    @tracked dimensionsUnit = 'cm';
    units = ['g', 'kg', 'lb', 'oz'];
    dimensionUnits = ['mm', 'cm', 'm', 'in', 'ft'];

    constructor() {
        super(...arguments);
        this.getSettings.perform();
    }

    get invalid() {
        return [this.maxWeight, this.length, this.width, this.height].some((value) => value !== '' && value !== null && !(Number(value) > 0));
    }

    apply(settings) {
        this.maxWeight = settings.value ?? '';
        this.unit = settings.unit;
        this.length = settings.length ?? '';
        this.width = settings.width ?? '';
        this.height = settings.height ?? '';
        this.dimensionsUnit = settings.dimensions_unit;
    }

    @task *getSettings() {
        try {
            const { maxOrderWeight } = yield this.fetch.get('fleet-ops/settings/max-order-weight');
            this.apply(maxOrderWeight);
        } catch (error) {
            this.notifications.serverError(error);
        }
    }

    @task *saveSettings() {
        if (this.invalid) {
            return;
        }
        try {
            const number = (value) => (value === '' || value === null ? null : Number(value));
            const { maxOrderWeight } = yield this.fetch.post('fleet-ops/settings/max-order-weight', {
                maxOrderWeight: {
                    value: number(this.maxWeight),
                    unit: this.unit,
                    length: number(this.length),
                    width: number(this.width),
                    height: number(this.height),
                    dimensions_unit: this.dimensionsUnit,
                },
            });
            this.apply(maxOrderWeight);
            this.notifications.success(this.intl.t('settings.order-limits.saved'));
        } catch (error) {
            this.notifications.serverError(error);
        }
    }
}
