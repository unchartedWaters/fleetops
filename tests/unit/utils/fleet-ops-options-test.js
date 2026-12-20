import fleetOpsOptions from 'dummy/utils/fleet-ops-options';
import { module, test } from 'qunit';

module('Unit | Utility | fleet-ops-options', function () {
    // TODO: Replace this with your real tests.
    test('it works', function (assert) {
        let result = fleetOpsOptions();
        assert.ok(result);
    });

    test('it offers per package as a rate calculation method with its band modes', function (assert) {
        const methods = fleetOpsOptions('serviceRateCalculationMethods').map((method) => method.value);
        const modes = fleetOpsOptions('serviceRatePerPackageModes').map((mode) => mode.value);

        assert.ok(methods.includes('per_package'));
        assert.deepEqual(modes, ['waypoint', 'per_waypoint']);
    });
});
