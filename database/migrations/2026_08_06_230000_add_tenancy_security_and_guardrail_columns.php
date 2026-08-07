<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'is_banned')) {
                $table->boolean('is_banned')->default(false);
            }
            if (! Schema::hasColumn('users', 'is_admin')) {
                $table->boolean('is_admin')->default(false);
            }
        });

        Schema::table('ad_metrics', function (Blueprint $table) {
            if (! Schema::hasColumn('ad_metrics', 'user_id')) {
                $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            }
        });

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('
                UPDATE ad_metrics AS m
                SET user_id = c.user_id
                FROM ad_campaigns AS c
                WHERE m.ad_campaign_id = c.id AND m.user_id IS NULL
            ');
        } else {
            $rows = DB::table('ad_metrics')
                ->join('ad_campaigns', 'ad_metrics.ad_campaign_id', '=', 'ad_campaigns.id')
                ->whereNull('ad_metrics.user_id')
                ->select('ad_metrics.id', 'ad_campaigns.user_id')
                ->get();

            foreach ($rows as $row) {
                DB::table('ad_metrics')->where('id', $row->id)->update(['user_id' => $row->user_id]);
            }
        }

        Schema::table('ad_campaigns', function (Blueprint $table) {
            if (! Schema::hasColumn('ad_campaigns', 'guardrail_min_roas')) {
                $table->decimal('guardrail_min_roas', 12, 4)->nullable();
            }
            if (! Schema::hasColumn('ad_campaigns', 'guardrail_max_cpa')) {
                $table->decimal('guardrail_max_cpa', 12, 4)->nullable();
            }
            if (! Schema::hasColumn('ad_campaigns', 'guardrail_cooldown_until')) {
                $table->timestamp('guardrail_cooldown_until')->nullable();
            }
        });

        // Replace nullable-unique with non-null platform_account_id uniqueness.
        Schema::table('connected_accounts', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'platform', 'platform_account_id']);
        });

        $accounts = DB::table('connected_accounts')
            ->whereNull('platform_account_id')
            ->orWhere('platform_account_id', '')
            ->get();

        foreach ($accounts as $account) {
            DB::table('connected_accounts')
                ->where('id', $account->id)
                ->update(['platform_account_id' => 'pending_'.$account->id]);
        }

        Schema::table('connected_accounts', function (Blueprint $table) use ($driver) {
            if ($driver === 'pgsql') {
                DB::statement('ALTER TABLE connected_accounts ALTER COLUMN platform_account_id SET NOT NULL');
            }
            $table->unique(['user_id', 'platform', 'platform_account_id']);
        });

        if ($driver === 'pgsql') {
            DB::statement('CREATE INDEX IF NOT EXISTS ai_actions_payload_gin ON ai_actions USING GIN (payload)');
            DB::statement('CREATE INDEX IF NOT EXISTS ai_actions_execution_result_gin ON ai_actions USING GIN (execution_result)');
            DB::statement('CREATE INDEX IF NOT EXISTS ai_actions_metadata_gin ON ai_actions USING GIN (metadata)');
            DB::statement('CREATE INDEX IF NOT EXISTS connected_accounts_meta_data_gin ON connected_accounts USING GIN (meta_data)');
            DB::statement('CREATE INDEX IF NOT EXISTS ad_campaigns_meta_data_gin ON ad_campaigns USING GIN (meta_data)');
            DB::statement('CREATE INDEX IF NOT EXISTS ad_campaigns_metrics_gin ON ad_campaigns USING GIN (metrics)');
            DB::statement('CREATE INDEX IF NOT EXISTS ad_recommendations_action_payload_gin ON ad_recommendations USING GIN (action_payload)');
        }
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS ai_actions_payload_gin');
            DB::statement('DROP INDEX IF EXISTS ai_actions_execution_result_gin');
            DB::statement('DROP INDEX IF EXISTS ai_actions_metadata_gin');
            DB::statement('DROP INDEX IF EXISTS connected_accounts_meta_data_gin');
            DB::statement('DROP INDEX IF EXISTS ad_campaigns_meta_data_gin');
            DB::statement('DROP INDEX IF EXISTS ad_campaigns_metrics_gin');
            DB::statement('DROP INDEX IF EXISTS ad_recommendations_action_payload_gin');
        }

        Schema::table('connected_accounts', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'platform', 'platform_account_id']);
        });

        Schema::table('connected_accounts', function (Blueprint $table) {
            $table->unique(['user_id', 'platform', 'platform_account_id']);
        });

        Schema::table('ad_campaigns', function (Blueprint $table) {
            $table->dropColumn(['guardrail_min_roas', 'guardrail_max_cpa', 'guardrail_cooldown_until']);
        });

        Schema::table('ad_metrics', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_banned', 'is_admin']);
        });
    }
};
