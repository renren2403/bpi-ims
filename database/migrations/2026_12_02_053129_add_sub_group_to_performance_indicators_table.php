<?php
#add_sub_group_to_performance_indicators_table.php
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
        Schema::table('performance_indicators', function (Blueprint $table) {
            $table->string('sub_group', 500)->nullable()->after('sub_program');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('performance_indicators', function (Blueprint $table) {
            $table->dropColumn('sub_group');
        });
    }
};
