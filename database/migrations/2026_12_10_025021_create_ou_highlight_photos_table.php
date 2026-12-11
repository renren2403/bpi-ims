<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ou_highlight_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ou_highlight_id')->constrained('ou_highlights')->cascadeOnDelete();
            $table->string('photo_path', 255);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['ou_highlight_id', 'sort_order'], 'ou_highlight_photos_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ou_highlight_photos');
    }
};
