import fleetOpsOptions from 'dummy/utils/fleet-ops-options';
import { module, test } from 'qunit';

module('Unit | Utility | fleet-ops-options', function () {
    // TODO: Replace this with your real tests.
    test('it works', function (assert) {
        let result = fleetOpsOptions();
        assert.ok(result);
    });

    test('it offers quantity tiered as a rate calculation method with its band modes', function (assert) {
        const methods = fleetOpsOptions('serviceRateCalculationMethods').map((method) => method.value);
        const modes = fleetOpsOptions('serviceRateQuantityTierModes').map((mode) => mode.value);

        assert.ok(methods.includes('quantity_tiered'));
        assert.deepEqual(modes, ['waypoint', 'per_waypoint']);
    });
});
