<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('drojio_quick_carts')) {
            Schema::create('drojio_quick_carts', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('customer_id')->unique();
                $table->unsignedBigInteger('quick_store_id');
                $table->timestamps();

                $table->foreign('quick_store_id')->references('id')->on('drojio_quick_stores')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('drojio_quick_cart_items')) {
            Schema::create('drojio_quick_cart_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('quick_cart_id');
                $table->unsignedBigInteger('product_id');
                $table->unsignedSmallInteger('quantity');
                $table->timestamps();

                $table->foreign('quick_cart_id')->references('id')->on('drojio_quick_carts')->cascadeOnDelete();
                $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
                $table->unique(['quick_cart_id', 'product_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_quick_cart_items');
        Schema::dropIfExists('drojio_quick_carts');
    }
};
