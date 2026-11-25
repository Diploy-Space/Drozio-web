<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_quick_inventory')) {
            return;
        }

        Schema::create('drojio_quick_inventory', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('quick_store_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('stock_quantity')->default(0);
            $table->unsignedInteger('reserved_quantity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('quick_store_id')->references('id')->on('drojio_quick_stores')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->unique(['quick_store_id', 'product_id'], 'drojio_quick_inventory_store_product_unique');
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_quick_inventory');
    }
};
