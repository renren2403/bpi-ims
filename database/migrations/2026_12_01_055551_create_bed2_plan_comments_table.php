<?php
#create_bed2_plan_comments_table.php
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
        Schema::create('bed2_plan_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bed2_plan_id')->constrained('bed2_plans')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cell_key', 50);
            $table->text('comment');
            $table->timestamps();

            $table->unique(['bed2_plan_id', 'cell_key'], 'bed2_plan_cell_comment_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bed2_plan_comments');
    }
};
