<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_quick_reservations')) {
            return;
        }

        Schema::create('drojio_quick_reservations', function (Blueprint $table) {
            $table->id();
            $table->char('reservation_group', 36);
            $table->unsignedBigInteger('quick_inventory_id');
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedInteger('quantity');
            $table->string('status', 20)->default('held');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->foreign('quick_inventory_id')->references('id')->on('drojio_quick_inventory')->cascadeOnDelete();
            $table->foreign('order_id')->references('id')->on('orders')->nullOnDelete();
            $table->index('reservation_group');
            $table->index(['status', 'expires_at']);
            $table->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_quick_reservations');
    }
};
