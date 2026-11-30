<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->renameColumn('xp_points', 'node_balance');
        });

        Schema::table('quizzes', function (Blueprint $table): void {
            $table->dropColumn('xp_awarded');
        });

        Schema::table('quiz_sessions', function (Blueprint $table): void {
            $table->renameColumn('dart_bonus_points', 'node_bonus');
            $table->renameColumn('xp_awarded', 'node_earned');
            $table->json('node_breakdown')->nullable();
            $table->boolean('timer_enabled')->default(false)->change();
        });

        Schema::table('session_participants', function (Blueprint $table): void {
            $table->renameColumn('dart_bonus_points', 'node_bonus');
            $table->renameColumn('xp_awarded', 'node_earned');
            $table->json('node_breakdown')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('session_participants', function (Blueprint $table): void {
            $table->dropColumn('node_breakdown');
            $table->renameColumn('node_bonus', 'dart_bonus_points');
            $table->renameColumn('node_earned', 'xp_awarded');
        });

        Schema::table('quiz_sessions', function (Blueprint $table): void {
            $table->dropColumn('node_breakdown');
            $table->renameColumn('node_bonus', 'dart_bonus_points');
            $table->renameColumn('node_earned', 'xp_awarded');
            $table->boolean('timer_enabled')->default(true)->change();
        });

        Schema::table('quizzes', function (Blueprint $table): void {
            $table->unsignedInteger('xp_awarded')->default(0);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->renameColumn('node_balance', 'xp_points');
        });
    }
};
