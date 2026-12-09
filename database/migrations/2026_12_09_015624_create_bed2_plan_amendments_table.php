<?php
#create_bed2_plan_amendments_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('bed2_plans', function (Blueprint $table): void {
            $table->unsignedInteger('baseline_version')->default(1)->after('status');
            $table->decimal('original_annual_target', 12, 2)->nullable()->after('baseline_version');
        });

        Schema::create('bed2_plan_amendments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bed2_plan_id')->constrained('bed2_plans')->cascadeOnDelete();
            $table->foreignId('operating_unit_id')->constrained('operating_units')->cascadeOnDelete();
            $table->foreignId('fund_source_id')->nullable()->constrained('fund_sources')->nullOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('from_version')->default(1);
            $table->unsignedInteger('to_version')->default(2);
            $table->string('amendment_type', 40);
            $table->string('reference_no', 120)->nullable();
            $table->text('justification');
            $table->json('previous_snapshot');
            $table->json('proposed_snapshot');
            $table->string('status', 30)->default('pending_head');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('head_endorsed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('head_endorsed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_remarks')->nullable();
            $table->timestamps();

            $table->index(['bed2_plan_id', 'status']);
            $table->index(['operating_unit_id', 'year', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bed2_plan_amendments');

        Schema::table('bed2_plans', function (Blueprint $table): void {
            $table->dropColumn(['baseline_version', 'original_annual_target']);
        });
    }
};
