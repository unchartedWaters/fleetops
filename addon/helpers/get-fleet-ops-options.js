import Helper from '@ember/component/helper';
import { inject as service } from '@ember/service';
import fleetOpsOptions from '../utils/fleet-ops-options';

// Extensions add rate calculation methods with
// registryService.register('fleet-ops', 'service-rate-calculation-methods', key, { label, value, description }).
const EXTENDED_OPTIONS = { serviceRateCalculationMethods: ['fleet-ops', 'service-rate-calculation-methods'] };

export default class GetFleetOpsOptionsHelper extends Helper {
    @service('universe/registry-service') registryService;

    compute([key]) {
        const options = fleetOpsOptions(key);
        const [section, list] = EXTENDED_OPTIONS[key] ?? [];

        return section ? [...options, ...this.registryService.getRegistry(section, list)] : options;
    }
}
