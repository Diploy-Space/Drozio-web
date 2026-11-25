<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_quick_stores')) {
            return;
        }

        Schema::create('drojio_quick_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('shop_id')->unique();
            $table->unsignedBigInteger('service_zone_id')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('pincode', 20)->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->boolean('is_accepting_orders')->default(true);
            $table->time('opens_at')->nullable();
            $table->time('closes_at')->nullable();
            $table->unsignedSmallInteger('prep_time_minutes')->default(10);
            $table->decimal('radius_km', 6, 2)->nullable();
            $table->timestamps();

            $table->foreign('shop_id')->references('id')->on('shops')->cascadeOnDelete();
            $table->foreign('service_zone_id')->references('id')->on('drojio_service_zones')->nullOnDelete();
            $table->index(['is_enabled', 'is_accepting_orders']);
            $table->index(['latitude', 'longitude']);
            $table->index('pincode');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_quick_stores');
    }
};
