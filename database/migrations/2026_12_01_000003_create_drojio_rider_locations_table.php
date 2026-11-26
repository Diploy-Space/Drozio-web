<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_rider_locations')) {
            return;
        }

        Schema::create('drojio_rider_locations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('rider_id');
            $table->unsignedBigInteger('assignment_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_m', 7, 1)->nullable();
            $table->decimal('heading', 5, 1)->nullable();
            $table->decimal('speed_kmh', 6, 1)->nullable();
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('rider_id')->references('id')->on('delivery_men')->cascadeOnDelete();
            $table->foreign('assignment_id')->references('id')->on('drojio_rider_assignments')->nullOnDelete();
            $table->index(['order_id', 'recorded_at']);
            $table->index(['rider_id', 'recorded_at']);
            $table->index('recorded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_rider_locations');
    }
};
