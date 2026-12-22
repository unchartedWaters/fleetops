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

        return response()->json(['service_rates' => CustomerServiceRate::where('customer_uuid', $customer->uuid)->pluck('service_rate_uuid')]);
    }

    public function updateServiceRates(Request $request, string $id)
    {
        $request->validate(['service_rates' => ['present', 'array'], 'service_rates.*' => ['string']]);

        $company  = session('company');
        $customer = $this->findCustomerForServiceRates($id);
        $wanted   = array_unique($request->input('service_rates'));
        $rates    = ServiceRate::where('company_uuid', $company)->where(fn ($q) => $q->whereIn('uuid', $wanted)->orWhereIn('public_id', $wanted))->pluck('uuid');

        if ($rates->count() !== count($wanted)) {
            return response()->error('Unknown service rate.', 422);
        }

        DB::transaction(function () use ($customer, $rates, $company) {
            CustomerServiceRate::where('customer_uuid', $customer->uuid)->forceDelete();
            foreach ($rates as $rate) {
                CustomerServiceRate::create(['company_uuid' => $company, 'customer_uuid' => $customer->uuid, 'service_rate_uuid' => $rate]);
            }
        });

        return response()->json(['service_rates' => $rates->values()]);
    }

    protected function findCustomerForServiceRates(string $id)
    {
        return $this->model::where('company_uuid', session('company'))->where(fn ($q) => $q->where('uuid', $id)->orWhere('public_id', $id))->firstOrFail();
    }
}
