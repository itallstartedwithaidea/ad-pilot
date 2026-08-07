<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_actions', function (Blueprint $table) {
            $table->text('rejection_reason')->nullable()->after('error_message');
            $table->jsonb('execution_result')->nullable()->after('rejection_reason');
            $table->jsonb('metadata')->nullable()->after('execution_result');
        });
    }

    public function down(): void
    {
        Schema::table('ai_actions', function (Blueprint $table) {
            $table->dropColumn(['rejection_reason', 'execution_result', 'metadata']);
        });
    }
};
