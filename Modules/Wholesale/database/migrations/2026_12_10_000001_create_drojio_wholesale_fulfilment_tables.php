<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drojio_wholesale_transporters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable()->index();
            $table->string('name', 150);
            $table->string('phone', 30)->nullable();
            $table->string('gst_number', 30)->nullable();
            $table->string('coverage', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('drojio_wholesale_fulfilments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->unique();
            $table->unsignedBigInteger('seller_id')->index();
            $table->string('method', 30);
            $table->string('status', 30)->default('pending')->index();
            $table->unsignedBigInteger('transporter_id')->nullable();
            $table->string('transporter_name', 150)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->string('driver_phone', 30)->nullable();
            $table->string('vehicle_number', 30)->nullable();
            $table->string('lr_number', 60)->nullable();
            $table->date('dispatch_date')->nullable();
            $table->date('expected_delivery_date')->nullable();
            $table->decimal('transport_charges', 14, 2)->default(0);
            $table->string('dispatch_document_path')->nullable();
            $table->string('provider', 30)->nullable();
            $table->string('provider_reference', 120)->nullable();
            $table->string('awb_number', 80)->nullable();
            $table->string('courier_name', 120)->nullable();
            $table->string('label_url', 500)->nullable();
            $table->string('tracking_url', 500)->nullable();
            $table->json('quote_snapshot')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('drojio_wholesale_warehouse_pickups', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('fulfilment_id')->index();
            $table->unsignedBigInteger('order_id')->unique();
            $table->string('warehouse_name', 150);
            $table->text('warehouse_address');
            $table->string('contact_phone', 30)->nullable();
            $table->string('status', 20)->default('ready')->index();
            $table->text('pickup_code');
            $table->unsignedTinyInteger('failed_attempts')->default(0);
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->string('receiver_name', 120)->nullable();
            $table->string('receiver_phone', 30)->nullable();
            $table->unsignedBigInteger('released_by_seller_id')->nullable();
            $table->timestamps();
        });

        Schema::create('drojio_wholesale_fulfilment_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('fulfilment_id')->index();
            $table->unsignedBigInteger('order_id')->index();
            $table->string('type', 50);
            $table->string('status', 30)->nullable();
            $table->string('actor_type', 20);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('note', 500)->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_wholesale_fulfilment_events');
        Schema::dropIfExists('drojio_wholesale_warehouse_pickups');
        Schema::dropIfExists('drojio_wholesale_fulfilments');
        Schema::dropIfExists('drojio_wholesale_transporters');
    }
};
