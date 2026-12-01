<?php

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
        if (Schema::hasColumn('performance_indicators', 'unit_of_measure')) {
            Schema::table('performance_indicators', function (Blueprint $table) {
                $table->dropColumn('unit_of_measure');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('performance_indicators', 'unit_of_measure')) {
            Schema::table('performance_indicators', function (Blueprint $table) {
                $table->string('unit_of_measure')->nullable()->after('name');
            });
        }
    }
};
