<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ad_campaign_id')->constrained('ad_campaigns')->cascadeOnDelete();
            $table->text('summary');
            $table->jsonb('recommendations_list')->nullable();
            $table->jsonb('suggested_ad_copies')->nullable();
            $table->string('status')->default('PENDING');
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['ad_campaign_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_recommendations');
    }
};
