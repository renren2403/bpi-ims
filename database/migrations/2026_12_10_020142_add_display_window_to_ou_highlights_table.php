<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ou_highlights', function (Blueprint $table): void {
            $table->date('display_start_date')->nullable()->after('highlight_date');
            $table->date('display_end_date')->nullable()->after('display_start_date');

            $table->index(['is_published', 'display_start_date', 'display_end_date'], 'ou_highlights_visible_window_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ou_highlights', function (Blueprint $table): void {
            $table->dropIndex('ou_highlights_visible_window_idx');
            $table->dropColumn(['display_start_date', 'display_end_date']);
        });
    }
};
