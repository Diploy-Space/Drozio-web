<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drojio_ai_usage_ledger')) {
            return;
        }

        Schema::create('drojio_ai_usage_ledger', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->unsignedBigInteger('job_id')->nullable();
            $table->string('kind', 20);
            $table->string('entry_type', 20);
            $table->integer('credits');
            $table->decimal('cost_amount', 12, 4)->default(0);
            $table->char('currency', 3)->default('USD');
            $table->string('provider', 60)->nullable();
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('seller_id')->references('id')->on('sellers')->cascadeOnDelete();
            $table->foreign('job_id')->references('id')->on('drojio_ai_jobs')->nullOnDelete();
            $table->index(['seller_id', 'created_at']);
            $table->index(['entry_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drojio_ai_usage_ledger');
    }
};
