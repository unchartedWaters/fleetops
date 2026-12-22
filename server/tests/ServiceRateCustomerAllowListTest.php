<?php

use Fleetbase\FleetOps\Models\ServiceRate;

/** An in-memory database with the three tables the scope reads. */
function fleetopsAllowListDatabase(): Illuminate\Database\SQLiteConnection
{
    $connection = new Illuminate\Database\SQLiteConnection(new PDO('sqlite::memory:'));
    $resolver   = new Illuminate\Database\ConnectionResolver(['default' => $connection, 'mysql' => $connection]);
    $resolver->setDefaultConnection('mysql');
    Illuminate\Database\Eloquent\Model::setConnectionResolver($resolver);

    $schema = $connection->getSchemaBuilder();
    foreach (['service_rates' => ['uuid', 'company_uuid'], 'contacts' => ['uuid', 'public_id'], 'vendors' => ['uuid', 'public_id'], 'customer_service_rates' => ['uuid', 'customer_uuid', 'service_rate_uuid']] as $table => $columns) {
        $schema->create($table, function ($blueprint) use ($columns) {
            $blueprint->increments('id');
            foreach ($columns as $column) {
                $blueprint->string($column)->nullable();
            }
            $blueprint->timestamps();
            $blueprint->timestamp('deleted_at')->nullable();
        });
    }

    foreach (['rate-a', 'rate-b', 'rate-c'] as $uuid) {
        $connection->table('service_rates')->insert(['uuid' => $uuid, 'company_uuid' => 'co']);
    }
    $connection->table('contacts')->insert(['uuid' => 'cust-limited', 'public_id' => 'contact_limited']);
    $connection->table('contacts')->insert(['uuid' => 'cust-open', 'public_id' => 'contact_open']);
    foreach (['rate-a', 'rate-b'] as $uuid) {
        $connection->table('customer_service_rates')->insert(['uuid' => 'row-' . $uuid, 'customer_uuid' => 'cust-limited', 'service_rate_uuid' => $uuid]);
    }

    return $connection;
}

function fleetopsAllowedRates(mixed $customer): array
{
    return ServiceRate::query()->allowedForCustomer($customer)->orderBy('uuid')->pluck('uuid')->all();
}

test('a customer with an allow-list sees only the listed service rates', function ($customer) {
    fleetopsAllowListDatabase();

    expect(fleetopsAllowedRates($customer))->toBe(['rate-a', 'rate-b']);
})->with(['uuid' => ['cust-limited'], 'public id' => ['contact_limited']]);

test('a customer with no allow-list sees every service rate', function () {
    fleetopsAllowListDatabase();

    expect(fleetopsAllowedRates('cust-open'))->toBe(['rate-a', 'rate-b', 'rate-c']);
});

test('no customer, or an unreadable one, leaves every service rate', function ($customer) {
    fleetopsAllowListDatabase();

    expect(fleetopsAllowedRates($customer))->toBe(['rate-a', 'rate-b', 'rate-c']);
})->with(['none' => [null], 'empty' => [''], 'array' => [['uuid' => 'cust-limited']]]);
