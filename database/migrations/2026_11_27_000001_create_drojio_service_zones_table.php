<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_service_zones')) {
            return;
        }

        Schema::create('drojio_service_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->decimal('radius_km', 6, 2)->default(5);
            $table->json('pincodes')->nullable();
            $table->time('opens_at')->default('08:00:00');
            $table->time('closes_at')->default('22:00:00');
            $table->string('timezone', 64)->default('UTC');
            $table->unsignedSmallInteger('delivery_target_minutes')->default(30);
            $table->unsignedSmallInteger('minutes_per_km')->default(4);
            $table->unsignedSmallInteger('rider_buffer_minutes')->default(5);
            $table->decimal('base_fee', 10, 2)->default(0);
            $table->decimal('per_km_fee', 10, 2)->default(0);
            $table->decimal('free_delivery_over', 12, 2)->nullable();
            $table->decimal('min_order_amount', 12, 2)->default(0);
            $table->timestamps();

            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_service_zones');
    }
};
