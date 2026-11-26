<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_rider_assignments')) {
            return;
        }

        Schema::create('drojio_rider_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('rider_id');
            $table->unsignedTinyInteger('sequence')->default(1);
            $table->string('status', 20)->default('offered');
            $table->unsignedTinyInteger('active_slot')->nullable();
            $table->string('pickup_code', 6)->nullable();
            $table->decimal('distance_to_store_km', 6, 2)->nullable();
            $table->timestamp('offered_at');
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamp('arrived_pickup_at')->nullable();
            $table->timestamp('picked_up_at')->nullable();
            $table->timestamp('otp_verified_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('reject_reason', 255)->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->timestamps();

            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
            $table->foreign('rider_id')->references('id')->on('delivery_men')->cascadeOnDelete();
            $table->unique(['order_id', 'active_slot'], 'drojio_rider_one_active_per_order');
            $table->unique(['order_id', 'rider_id', 'sequence'], 'drojio_rider_order_rider_sequence');
            $table->index(['rider_id', 'status']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_rider_assignments');
    }
};
