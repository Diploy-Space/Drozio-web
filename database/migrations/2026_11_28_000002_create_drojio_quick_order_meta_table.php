<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_quick_order_meta')) {
            return;
        }

        Schema::create('drojio_quick_order_meta', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->unsignedBigInteger('quick_store_id');
            $table->unsignedBigInteger('service_zone_id')->nullable();
            $table->char('reservation_group', 36)->nullable();
            $table->string('status', 20)->default('placed');
            $table->decimal('distance_km', 6, 2)->nullable();
            $table->decimal('delivery_fee', 10, 2)->default(0);
            $table->unsignedSmallInteger('estimated_minutes');
            $table->unsignedSmallInteger('target_minutes');
            $table->timestamp('estimated_delivery_at')->nullable();
            $table->timestamp('accept_deadline_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 20)->nullable();
            $table->string('cancel_reason', 255)->nullable();
            $table->boolean('refund_required')->default(false);
            $table->timestamps();

            $table->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
            $table->foreign('quick_store_id')->references('id')->on('drojio_quick_stores')->restrictOnDelete();
            $table->foreign('service_zone_id')->references('id')->on('drojio_service_zones')->nullOnDelete();
            $table->index(['quick_store_id', 'status']);
            $table->index(['status', 'accept_deadline_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_quick_order_meta');
    }
};
