<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('question_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('quiz_id')->nullable()->constrained('quizzes')->nullOnDelete();
            $table->foreignId('question_id')->nullable()->constrained('questions')->nullOnDelete();
            $table->string('attempt_type', 16);
            $table->unsignedBigInteger('attempt_id');
            $table->unsignedBigInteger('reported_question_id');
            $table->text('question_text_snapshot');
            $table->text('correct_answer_snapshot');
            $table->json('options_snapshot')->nullable();
            $table->text('selected_answer_snapshot')->nullable();
            $table->enum('reason', [
                'wrong_answer',
                'ambiguous',
                'typo_unclear_wording',
                'other',
            ]);
            $table->string('details', 500)->nullable();
            $table->enum('status', ['open', 'resolved', 'dismissed'])->default('open');
            $table->timestamp('resolved_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['reporter_user_id', 'attempt_type', 'attempt_id', 'reported_question_id'],
                'question_reports_attempt_question_unique',
            );
            $table->index(['quiz_id', 'status'], 'question_reports_quiz_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_reports');
    }
};
