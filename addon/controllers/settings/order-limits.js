import Controller from '@ember/controller';
import { tracked } from '@glimmer/tracking';
import { inject as service } from '@ember/service';
import { task } from 'ember-concurrency';

/**
 * The organization's maximum weight for one package, for orders without a quoted service rate
 * (a rate's own maximum weight wins). A package over it is left out of the order.
 */
export default class SettingsOrderLimitsController extends Controller {
    @service fetch;
    @service notifications;
    @service intl;
    @tracked maxWeight = '';
    @tracked unit = 'kg';
    units = ['g', 'kg', 'lb', 'oz'];

    constructor() {
        super(...arguments);
        this.getSettings.perform();
    }

    get invalid() {
        return this.maxWeight !== '' && this.maxWeight !== null && !(Number(this.maxWeight) > 0);
    }

    @task *getSettings() {
        try {
            const { maxOrderWeight } = yield this.fetch.get('fleet-ops/settings/max-order-weight');
            this.maxWeight = maxOrderWeight.value ?? '';
            this.unit = maxOrderWeight.unit;
        } catch (error) {
            this.notifications.serverError(error);
        }
    }

    @task *saveSettings() {
        if (this.invalid) {
            return;
        }
        try {
            const { maxOrderWeight } = yield this.fetch.post('fleet-ops/settings/max-order-weight', { maxOrderWeight: { value: this.maxWeight === '' ? null : Number(this.maxWeight), unit: this.unit } });
            this.maxWeight = maxOrderWeight.value ?? '';
            this.notifications.success(this.intl.t('settings.order-limits.saved'));
        } catch (error) {
            this.notifications.serverError(error);
        }
    }
}
