<?php
#add_target_mode_to_bed2_plans_table.php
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
        Schema::table('bed2_plans', function (Blueprint $table) {
            $table->string('target_mode', 20)->default('cumulative')->after('annual_target');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bed2_plans', function (Blueprint $table) {
            $table->dropColumn('target_mode');
        });
    }
};
