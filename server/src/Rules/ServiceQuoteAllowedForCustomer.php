<?php

namespace Fleetbase\FleetOps\Rules;

use Fleetbase\FleetOps\Models\ServiceQuote;
use Fleetbase\FleetOps\Models\ServiceRate;
use Illuminate\Contracts\Validation\Rule;

/**
 * A service quote can only be ordered by a customer who may use its service rate. A quote with no
 * service rate (an integrated vendor's, say), or an order with no customer, always passes.
 */
class ServiceQuoteAllowedForCustomer implements Rule
{
    /** @param string $quoteColumn the service_quotes column the request names the quote by: uuid or public_id */
    public function __construct(private readonly string $quoteColumn, private readonly mixed $customer)
    {
    }

    public function passes($attribute, $value)
    {
        $rateUuid = ServiceQuote::where($this->quoteColumn, $value)->value('service_rate_uuid');

        return $rateUuid === null || ServiceRate::where('uuid', $rateUuid)->allowedForCustomer($this->customer)->exists();
    }

    public function message()
    {
        return 'The customer cannot use the service rate of this service quote.';
    }
}
