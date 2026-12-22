import Component from '@glimmer/component';
import { tracked } from '@glimmer/tracking';
import { inject as service } from '@ember/service';
import { task } from 'ember-concurrency';

/**
 * The service rates a customer (a contact or a vendor) is limited to; empty means every rate.
 * Args: @resource the contact or vendor, @path the API collection, "contacts" or "vendors".
 */
export default class CustomerServiceRateLimitsComponent extends Component {
    @service fetch;
    @service store;
    @service notifications;

    @tracked serviceRates = [];

    constructor() {
        super(...arguments);
        this.loadServiceRates.perform();
    }

    @task *loadServiceRates() {
        try {
            const { service_rates: uuids } = yield this.fetch.get(`${this.args.path}/${this.args.resource.id}/service-rates`);
            const all = yield this.store.query('service-rate', {});
            this.serviceRates = all.filter((rate) => uuids.includes(rate.id));
        } catch (err) {
            this.notifications.serverError(err);
        }
    }

    @task *setServiceRates(rates) {
        try {
            yield this.fetch.put(`${this.args.path}/${this.args.resource.id}/service-rates`, { service_rates: rates.map((rate) => rate.id) });
            this.serviceRates = rates;
        } catch (err) {
            this.notifications.serverError(err);
        }
    }
}
