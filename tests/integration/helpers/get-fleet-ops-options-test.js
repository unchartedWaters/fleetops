import { module, test } from 'qunit';
import { setupRenderingTest } from 'dummy/tests/helpers';
import { render } from '@ember/test-helpers';
import { hbs } from 'ember-cli-htmlbars';

module('Integration | Helper | get-fleet-ops-options', function (hooks) {
    setupRenderingTest(hooks);

    test('it lists the built-in rate calculation methods', async function (assert) {
        await render(hbs`{{#each (get-fleet-ops-options "serviceRateCalculationMethods") as |method|}}<i>{{method.value}}</i>{{/each}}`);

        assert.dom('i').exists({ count: 6 });
        assert.dom('i:last-child').hasText('algo');
    });

    test('it adds the rate calculation methods an extension registered', async function (assert) {
        const registry = this.owner.lookup('service:universe/registry-service');
        registry.register('fleet-ops', 'service-rate-calculation-methods', 'acme-tiers', { label: 'Acme tiers', value: 'acme-tiers', description: 'Priced by Acme.' });

        await render(hbs`{{#each (get-fleet-ops-options "serviceRateCalculationMethods") as |method|}}<i>{{method.value}}</i>{{/each}}`);

        assert.dom('i').exists({ count: 7 });
        assert.dom('i:last-child').hasText('acme-tiers');
    });

    test('options other than the rate calculation methods are not extended', async function (assert) {
        const registry = this.owner.lookup('service:universe/registry-service');
        registry.register('fleet-ops', 'service-rate-calculation-methods', 'acme-tiers', { label: 'Acme tiers', value: 'acme-tiers' });

        await render(hbs`{{#each (get-fleet-ops-options "serviceRateCodCalculationMethods") as |method|}}<i>{{method.value}}</i>{{/each}}`);

        assert.dom('i').exists({ count: 2 });
    });
});
