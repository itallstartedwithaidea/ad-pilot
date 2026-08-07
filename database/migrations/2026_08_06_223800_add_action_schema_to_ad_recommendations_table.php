<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ad_recommendations', function (Blueprint $table) {
            $table->string('action_type')->default('NONE')->after('status');
            $table->jsonb('action_payload')->nullable()->after('action_type');
        });
    }

    public function down(): void
    {
        Schema::table('ad_recommendations', function (Blueprint $table) {
            $table->dropColumn(['action_type', 'action_payload']);
        });
    }
};
