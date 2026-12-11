<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ou_highlights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('operating_unit_id')->nullable()->constrained('operating_units')->nullOnDelete();
            $table->string('title', 200);
            $table->string('category', 80)->default('Accomplishment');
            $table->string('highlight_date', 80)->nullable();
            $table->string('summary', 500);
            $table->text('body');
            $table->string('photo_path', 255)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_published', 'sort_order'], 'ou_highlights_published_order_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ou_highlights');
    }
};
