<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table): void {
            $table->string('language')->nullable();
            $table->boolean('timer_enabled')->default(true);
            $table->string('dart_mode')->nullable();
            $table->unsignedInteger('xp_awarded')->default(0);
            $table->unsignedTinyInteger('seconds_per_question')->default(30)->change();
        });

        Schema::table('quiz_sessions', function (Blueprint $table): void {
            $table->boolean('timer_enabled')->default(true);
            $table->string('dart_mode')->nullable();
            $table->boolean('bonus_pending')->default(false);
            $table->unsignedInteger('dart_bonus_points')->default(0);
            $table->unsignedInteger('xp_awarded')->default(0);
            $table->unsignedTinyInteger('seconds_per_question')->default(30)->change();
        });

        Schema::table('uploaded_files', function (Blueprint $table): void {
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('page_count')->nullable();
        });

        Schema::table('session_participants', function (Blueprint $table): void {
            $table->boolean('bonus_pending')->default(false);
            $table->unsignedInteger('dart_bonus_points')->default(0);
            $table->unsignedInteger('xp_awarded')->default(0);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('xp_points')->default(0);
            $table->unsignedInteger('quiz_streak')->default(0);
            $table->date('last_quiz_completed_on')->nullable();
            $table->json('badges')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['xp_points', 'quiz_streak', 'last_quiz_completed_on', 'badges']);
        });

        Schema::table('session_participants', function (Blueprint $table): void {
            $table->dropColumn(['bonus_pending', 'dart_bonus_points', 'xp_awarded']);
        });

        Schema::table('uploaded_files', function (Blueprint $table): void {
            $table->dropColumn(['file_size', 'page_count']);
        });

        Schema::table('quiz_sessions', function (Blueprint $table): void {
            $table->dropColumn(['timer_enabled', 'dart_mode', 'bonus_pending', 'dart_bonus_points', 'xp_awarded']);
            $table->unsignedTinyInteger('seconds_per_question')->default(20)->change();
        });

        Schema::table('quizzes', function (Blueprint $table): void {
            $table->dropColumn(['language', 'timer_enabled', 'dart_mode', 'xp_awarded']);
            $table->unsignedTinyInteger('seconds_per_question')->default(20)->change();
        });
    }
};
