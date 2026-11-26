<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_men', function (Blueprint $table) {
            if (! Schema::hasColumn('delivery_men', 'quick_enabled')) {
                $table->boolean('quick_enabled')->default(false);
            }

            if (! Schema::hasColumn('delivery_men', 'quick_capacity')) {
                $table->unsignedTinyInteger('quick_capacity')->default(1);
            }

            if (! Schema::hasColumn('delivery_men', 'last_latitude')) {
                $table->decimal('last_latitude', 10, 7)->nullable();
                $table->decimal('last_longitude', 10, 7)->nullable();
                $table->timestamp('last_location_at')->nullable();
            }
        });

        Schema::table('delivery_men', function (Blueprint $table) {
            $table->index(['is_online', 'quick_enabled'], 'delivery_men_online_quick_index');
        });
    }

    public function down(): void
    {
        Schema::table('delivery_men', function (Blueprint $table) {
            $table->dropIndex('delivery_men_online_quick_index');
        });

        Schema::table('delivery_men', function (Blueprint $table) {
            $table->dropColumn(['quick_enabled', 'quick_capacity', 'last_latitude', 'last_longitude', 'last_location_at']);
        });
    }
};
