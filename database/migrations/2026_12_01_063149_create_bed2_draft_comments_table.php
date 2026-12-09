<?php
#create_bed2_draft_comments_table.php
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
        Schema::create('bed2_draft_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operating_unit_id')->constrained('operating_units')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('comment');
            $table->timestamps();

            $table->unique(['operating_unit_id', 'year'], 'bed2_draft_comment_ou_year_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bed2_draft_comments');
    }
};
