<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connected_account_id')->nullable()->constrained('connected_accounts')->nullOnDelete();

            // Output type: passive (text only / report) or actionable (requires an action)
            $table->string('type')->default('passive');

            // Action status: draft, pending_approval, approved, rejected, executed, failed
            $table->string('status')->default('draft');

            // Target platform (if any)
            $table->string('platform')->nullable();

            // Action type (e.g., publish_post, schedule_post, generate_report)
            $table->string('action_type')->nullable();

            // Response content (plain text or action summary)
            $table->text('content');

            // Structured payload data for the action (PostgreSQL JSONB)
            // Contains: full post text, attachments, tags, etc.
            $table->jsonb('payload')->nullable();

            // Model and provider used for generation (for audit purposes)
            $table->string('ai_provider')->nullable(); // openrouter, anthropic
            $table->string('ai_model')->nullable();    // llama-3.3-70b, claude-3-5-sonnet

            // Scheduled and execution timestamps
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('executed_at')->nullable();

            // Error message in case of execution failure
            $table->text('error_message')->nullable();

            $table->timestamps();

            // Indexes for query performance with PostgreSQL
            $table->index(['user_id', 'status']);
            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_actions');
    }
};
