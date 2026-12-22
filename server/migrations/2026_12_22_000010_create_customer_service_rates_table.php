<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The service rates a customer may use. A customer with no rows here may use every
 * service rate, as before; a customer with rows may use only those rates, and the one at
 * position 0 is the customer's default.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('customer_service_rates')) {
            Schema::create('customer_service_rates', function (Blueprint $table) {
                $table->increments('id');
                $table->uuid('uuid')->unique();
                $table->uuid('company_uuid')->nullable()->index();
                $table->uuid('customer_uuid');
                $table->string('customer_type')->nullable();
                $table->uuid('service_rate_uuid');
                $table->unsignedSmallInteger('position')->default(0);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['customer_uuid', 'service_rate_uuid'], 'customer_service_rates_unique');
                $table->index('service_rate_uuid');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_service_rates');
    }
};
