<?php
#add_fund_source_id_to_bed2_and_mmonthly_tables.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bed2_plans', function (Blueprint $table): void {
            $table->foreignId('fund_source_id')
                ->nullable()
                ->after('year')
                ->constrained('fund_sources')
                ->nullOnDelete();
            $table->index('operating_unit_id', 'bed2_plans_ou_idx');
            $table->unique(
                ['operating_unit_id', 'performance_indicator_id', 'year', 'fund_source_id'],
                'bed2_ou_ind_year_fund_unique'
            );
        });

        Schema::table('bed2_draft_comments', function (Blueprint $table): void {
            $table->foreignId('fund_source_id')
                ->nullable()
                ->after('year')
                ->constrained('fund_sources')
                ->nullOnDelete();
            $table->index('operating_unit_id', 'bed2_draft_comments_ou_idx');
            $table->unique(
                ['operating_unit_id', 'year', 'fund_source_id'],
                'bed2_draft_comment_ou_year_fund_unique'
            );
        });

        Schema::table('monthly_reports', function (Blueprint $table): void {
            $table->foreignId('fund_source_id')
                ->nullable()
                ->after('reporting_period_id')
                ->constrained('fund_sources')
                ->nullOnDelete();
            $table->index('operating_unit_id', 'monthly_reports_ou_idx');
            $table->unique(
                ['operating_unit_id', 'reporting_period_id', 'fund_source_id'],
                'monthly_rep_ou_period_fund_unique'
            );
        });

        $now = now();
        $defaultFundId = DB::table('fund_sources')->where('code', 'GAA')->value('id');

        if (! $defaultFundId) {
            $defaultFundId = DB::table('fund_sources')->insertGetId([
                'code' => 'GAA',
                'name' => 'Regular / General Appropriations Act (GAA)',
                'description' => 'Regular agency appropriation under the General Appropriations Act (GAA).',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('bed2_plans')->whereNull('fund_source_id')->update(['fund_source_id' => $defaultFundId]);
        DB::table('bed2_draft_comments')->whereNull('fund_source_id')->update(['fund_source_id' => $defaultFundId]);
        DB::table('monthly_reports')->whereNull('fund_source_id')->update(['fund_source_id' => $defaultFundId]);

        Schema::table('bed2_plans', function (Blueprint $table): void {
            $table->dropUnique('bed2_ou_indicator_year_unique');
        });

        Schema::table('bed2_draft_comments', function (Blueprint $table): void {
            $table->dropUnique('bed2_draft_comment_ou_year_unique');
        });

        Schema::table('monthly_reports', function (Blueprint $table): void {
            $table->dropUnique(['operating_unit_id', 'reporting_period_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('monthly_reports', function (Blueprint $table): void {
            $table->unique(['operating_unit_id', 'reporting_period_id']);
            $table->dropUnique('monthly_rep_ou_period_fund_unique');
            $table->dropIndex('monthly_reports_ou_idx');
            $table->dropConstrainedForeignId('fund_source_id');
        });

        Schema::table('bed2_draft_comments', function (Blueprint $table): void {
            $table->unique(['operating_unit_id', 'year'], 'bed2_draft_comment_ou_year_unique');
            $table->dropUnique('bed2_draft_comment_ou_year_fund_unique');
            $table->dropIndex('bed2_draft_comments_ou_idx');
            $table->dropConstrainedForeignId('fund_source_id');
        });

        Schema::table('bed2_plans', function (Blueprint $table): void {
            $table->unique(['operating_unit_id', 'performance_indicator_id', 'year'], 'bed2_ou_indicator_year_unique');
            $table->dropUnique('bed2_ou_ind_year_fund_unique');
            $table->dropIndex('bed2_plans_ou_idx');
            $table->dropConstrainedForeignId('fund_source_id');
        });
    }
};
