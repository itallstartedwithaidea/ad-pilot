<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamp('period_start');
            $table->timestamp('period_end');
            $table->jsonb('metrics_summary'); // Metrics summary
            $table->jsonb('insights')->nullable(); // Key insights
            $table->jsonb('recommendations')->nullable(); // Direct recommendations
            $table->timestamps();

            $table->index(['user_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_reports');
    }
};
