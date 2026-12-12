# Service rate extension points

An extension can add its own rate calculation method to service rates without changing Fleet-Ops. Four pieces work together.

## 1. Offer the method in the console

Register an option in the `fleet-ops` / `service-rate-calculation-methods` registry. It then shows in the "Rate calculation method" dropdown on the service rate form and in the details view.

```js
registryService.register('fleet-ops', 'service-rate-calculation-methods', 'acme-tiers', {
    label: 'Acme tiers',
    value: 'acme-tiers',
    description: 'Priced by the Acme extension.',
});
```

## 2. Render the method's settings

Register a component on `fleet-ops:component:service-rate:form:method`. It receives `@resource` (the service rate) and `@method` (the selected rate calculation method), so it should render only for its own method.

```js
registryService.registerRenderableComponent('fleet-ops:component:service-rate:form:method', new ExtensionComponent('@acme/engine', 'service-rate/acme-tiers'));
```

## 3. Accept the method on the server

`ServiceRate::registerCalculationMethod()` makes the method valid in `CreateServiceRateRequest` and prices quotes for rates that use it.

```php
ServiceRate::registerCalculationMethod('acme-tiers', function (ServiceRate $rate, array $context): array {
    // $context: entities, waypoints, total_distance (m), total_time (s), payload (null for a preliminary quote)
    return [['details' => 'Tier 2', 'amount' => 750, 'code' => 'BASE_FEE']];
});
```

Each returned line has `details`, `amount` (minor units) and an optional `code`. The amounts are added to the quote after the base fee. Rates whose method nobody registered price only the base fee, as before.

`ServiceRate::calculationMethods()` lists the built-in and registered methods.
