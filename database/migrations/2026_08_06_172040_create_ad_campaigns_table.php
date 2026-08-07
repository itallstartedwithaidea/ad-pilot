<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('platform')->default('linkedin');
            $table->string('external_campaign_id')->nullable();
            $table->string('status')->default('draft');
            $table->jsonb('metrics')->nullable();
            $table->jsonb('meta_data')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'platform']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_campaigns');
    }
};
