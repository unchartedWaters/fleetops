<?php

namespace Fleetbase\FleetOps\Models;

use Fleetbase\Models\Model;
use Fleetbase\Traits\HasUuid;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One service rate a customer may use. See ServiceRate::scopeAllowedForCustomer().
 */
class CustomerServiceRate extends Model
{
    use HasUuid;

    protected $table = 'customer_service_rates';

    protected $fillable = ['company_uuid', 'customer_uuid', 'customer_type', 'service_rate_uuid', 'position'];

    protected $searchableColumns = [];

    public function serviceRate(): BelongsTo
    {
        return $this->belongsTo(ServiceRate::class);
    }
}
