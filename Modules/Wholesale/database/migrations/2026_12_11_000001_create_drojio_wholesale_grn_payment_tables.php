<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drojio_wholesale_grns', function (Blueprint $table) {
            $table->id();
            $table->string('grn_number', 40)->unique();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('customer_id')->index();
            $table->unsignedBigInteger('seller_id')->index();
            $table->string('status', 20)->default('draft')->index();
            $table->string('warehouse_name', 150)->nullable();
            $table->string('receiver_name', 120);
            $table->string('receiver_phone', 30);
            $table->timestamp('received_at')->nullable();
            $table->string('remarks', 500)->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedBigInteger('verified_by_admin_id')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('verification_note', 500)->nullable();
            $table->string('adjustment_reference', 80)->nullable();
            $table->timestamps();
        });

        Schema::create('drojio_wholesale_grn_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grn_id')->index();
            $table->unsignedBigInteger('order_detail_id')->index();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedInteger('dispatched_qty');
            $table->unsignedInteger('received_qty');
            $table->unsignedInteger('accepted_qty');
            $table->unsignedInteger('shortage_qty')->default(0);
            $table->unsignedInteger('damaged_qty')->default(0);
            $table->unsignedInteger('rejected_qty')->default(0);
            $table->string('remarks', 300)->nullable();
            $table->timestamps();
        });

        Schema::create('drojio_wholesale_grn_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grn_id')->index();
            $table->string('path');
            $table->string('original_name', 191);
            $table->string('mime_type', 100);
            $table->timestamps();
        });

        Schema::create('drojio_wholesale_grn_disputes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grn_id')->index();
            $table->unsignedBigInteger('customer_id');
            $table->string('reason', 1000);
            $table->string('status', 20)->default('open')->index();
            $table->string('resolution_note', 500)->nullable();
            $table->string('adjustment_reference', 80)->nullable();
            $table->unsignedBigInteger('resolved_by_admin_id')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('drojio_wholesale_payment_evidences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id')->index();
            $table->unsignedBigInteger('customer_id')->index();
            $table->decimal('amount', 14, 2);
            $table->decimal('approved_amount', 14, 2)->nullable();
            $table->string('utr_reference', 80)->index();
            $table->date('payment_date');
            $table->string('receipt_path');
            $table->string('note', 500)->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->string('rejection_reason', 500)->nullable();
            $table->unsignedBigInteger('reviewed_by_admin_id')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_wholesale_payment_evidences');
        Schema::dropIfExists('drojio_wholesale_grn_disputes');
        Schema::dropIfExists('drojio_wholesale_grn_attachments');
        Schema::dropIfExists('drojio_wholesale_grn_items');
        Schema::dropIfExists('drojio_wholesale_grns');
    }
};
