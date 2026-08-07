<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connected_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Platform name: facebook, linkedin, youtube, x, tiktok
            $table->string('platform');

            // Account ID on the platform itself
            $table->string('platform_account_id')->nullable();
            $table->string('account_name')->nullable();

            // Tokens (will be encrypted in the Model)
            $table->text('access_token');
            $table->text('refresh_token')->nullable();
            $table->timestamp('expires_at')->nullable();

            // Additional settings in JSONB format (PostgreSQL specific)
            $table->jsonb('meta_data')->nullable();

            $table->timestamps();

            // Prevent duplicate accounts for the same user
            $table->unique(['user_id', 'platform', 'platform_account_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connected_accounts');
    }
};
