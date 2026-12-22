<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The per package rate calculation method's columns: the number of packages the base fee includes, and optional limits: size limits above which
 * the oversize fee is charged for each package, an overweight limit with its own overweight fee, and a maximum weight
 * above which the order can't be accepted. An empty limit is not checked.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('service_rates') || Schema::hasColumn('service_rates', 'oversize_fee')) {
            return;
        }

        Schema::table('service_rates', function (Blueprint $table) {
            $table->unsignedInteger('base_quantity')->default(1);
            $table->decimal('oversize_length', 10, 2)->nullable();
            $table->decimal('oversize_width', 10, 2)->nullable();
            $table->decimal('oversize_height', 10, 2)->nullable();
            $table->string('oversize_dimensions_unit', 8)->nullable();
            $table->decimal('overweight', 10, 2)->nullable();
            $table->decimal('max_weight', 10, 2)->nullable();
            $table->string('weight_limit_unit', 8)->nullable();
            $table->integer('oversize_fee')->default(0)->nullable();
            $table->integer('overweight_fee')->default(0)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('service_rates', function (Blueprint $table) {
            $table->dropColumn(['base_quantity', 'oversize_length', 'oversize_width', 'oversize_height', 'oversize_dimensions_unit', 'overweight', 'max_weight', 'weight_limit_unit', 'oversize_fee', 'overweight_fee']);
        });
    }
};
