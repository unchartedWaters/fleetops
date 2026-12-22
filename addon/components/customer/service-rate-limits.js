import Component from '@glimmer/component';
import { tracked } from '@glimmer/tracking';
import { inject as service } from '@ember/service';
import { action } from '@ember/object';
import { task } from 'ember-concurrency';

/**
 * The service rates a customer (a contact or a vendor) is limited to: an allow-list. Empty means
 * every rate is available. The first rate is the customer's default, preselected on new orders.
 * Args: @resource the contact or vendor, @path the API collection, "contacts" or "vendors".
 */
export default class CustomerServiceRateLimitsComponent extends Component {
    @service fetch;
    @service store;
    @service notifications;

    @tracked serviceRates = [];
    // Holds the picker's choice until it is saved, so the picker can be cleared again.
    @tracked picked = null;
    // Saving replaces the whole list, so nothing may be changed until the saved list has loaded.
    @tracked isLoaded = false;

    constructor() {
        super(...arguments);
        this.loadServiceRates.perform();
    }

    @task *loadServiceRates() {
        try {
            const { service_rates: uuids } = yield this.fetch.get(`${this.args.path}/${this.args.resource.id}/service-rates`);
            const all = yield this.store.query('service-rate', { limit: -1 });
            this.serviceRates = uuids.map((uuid) => all.find((rate) => rate.id === uuid)).filter(Boolean);
            this.isLoaded = true;
        } catch (err) {
            this.notifications.serverError(err);
        }
    }

    // One save at a time: each sends the whole list.
    @task({ drop: true }) *saveServiceRates(rates) {
        try {
            yield this.fetch.put(`${this.args.path}/${this.args.resource.id}/service-rates`, { service_rates: rates.map((rate) => rate.id) });
            this.serviceRates = rates;
        } catch (err) {
            this.notifications.serverError(err);
        } finally {
            this.picked = null;
        }
    }

    @action addServiceRate(rate) {
        if (!rate) return;
        this.picked = rate;
        const listed = this.serviceRates.some((item) => item.id === rate.id);
        this.saveServiceRates.perform(listed ? this.serviceRates : [...this.serviceRates, rate]);
    }

    @action removeServiceRate(rate) {
        this.saveServiceRates.perform(this.serviceRates.filter((item) => item.id !== rate.id));
    }

    @action moveServiceRate(rate, offset) {
        const rates = [...this.serviceRates];
        const from = rates.indexOf(rate);
        const to = from + offset;
        if (to < 0 || to >= rates.length) return;
        rates.splice(to, 0, rates.splice(from, 1)[0]);
        this.saveServiceRates.perform(rates);
    }
}
