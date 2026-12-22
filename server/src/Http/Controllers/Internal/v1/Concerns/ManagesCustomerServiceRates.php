<?php

namespace Fleetbase\FleetOps\Http\Controllers\Internal\v1\Concerns;

use Fleetbase\FleetOps\Models\CustomerServiceRate;
use Fleetbase\FleetOps\Models\ServiceRate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read and replace the service rates a customer is limited to. The controller's model is the
 * customer: a contact or a vendor. An empty list lifts the limit.
 */
trait ManagesCustomerServiceRates
{
    public function serviceRates(string $id)
    {
        $customer = $this->findCustomerForServiceRates($id);

        return response()->json(['service_rates' => CustomerServiceRate::where('customer_uuid', $customer->uuid)->orderBy('position')->pluck('service_rate_uuid')]);
    }

    public function updateServiceRates(Request $request, string $id)
    {
        $request->validate(['service_rates' => ['present', 'array'], 'service_rates.*' => ['string']]);

        $company  = session('company');
        $customer = $this->findCustomerForServiceRates($id);
        $wanted   = array_values(array_unique($request->input('service_rates')));
        $found    = ServiceRate::where('company_uuid', $company)->where(fn ($q) => $q->whereIn('uuid', $wanted)->orWhereIn('public_id', $wanted))->get(['uuid', 'public_id']);

        // Keep the order the caller sent: the first rate is the customer's default.
        $rates = collect($wanted)->map(fn ($id) => $found->first(fn ($rate) => $rate->uuid === $id || $rate->public_id === $id)?->uuid);

        if ($rates->contains(null)) {
            return response()->error('Unknown service rate.', 422);
        }

        DB::transaction(function () use ($customer, $rates, $company) {
            CustomerServiceRate::where('customer_uuid', $customer->uuid)->forceDelete();
            foreach ($rates->values() as $position => $rate) {
                CustomerServiceRate::create(['company_uuid' => $company, 'customer_uuid' => $customer->uuid, 'service_rate_uuid' => $rate, 'position' => $position]);
            }
        });

        return response()->json(['service_rates' => $rates->values()]);
    }

    protected function findCustomerForServiceRates(string $id)
    {
        return $this->model::where('company_uuid', session('company'))->where(fn ($q) => $q->where('uuid', $id)->orWhere('public_id', $id))->firstOrFail();
    }
}
