<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULTS = [
        ['channel' => 'whatsapp', 'delay_seconds' => 60, 'max_attempts' => 2, 'retry_interval_seconds' => 30, 'is_active' => true],
        ['channel' => 'email', 'delay_seconds' => 60, 'max_attempts' => 2, 'retry_interval_seconds' => 30, 'is_active' => true],
        ['channel' => 'voice', 'delay_seconds' => 90, 'max_attempts' => 2, 'retry_interval_seconds' => 30, 'is_active' => true],
        ['channel' => 'auto_cancel', 'delay_seconds' => 300, 'max_attempts' => 1, 'retry_interval_seconds' => 0, 'is_active' => false],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('drojio_escalation_steps')) {
            Schema::create('drojio_escalation_steps', function (Blueprint $table) {
                $table->id();
                $table->string('channel', 20);
                $table->unsignedInteger('delay_seconds');
                $table->unsignedTinyInteger('max_attempts')->default(1);
                $table->unsignedInteger('retry_interval_seconds')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->index(['is_active', 'delay_seconds']);
            });

            $now = now();

            DB::table('drojio_escalation_steps')->insert(array_map(
                fn (array $step) => $step + ['created_at' => $now, 'updated_at' => $now],
                self::DEFAULTS,
            ));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_escalation_steps');
    }
};
