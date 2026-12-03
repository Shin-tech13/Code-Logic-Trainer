<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if ($this->hasColumns('quiz_sessions', ['student_id', 'type', 'status', 'updated_at'])) {
            Schema::table('quiz_sessions', function (Blueprint $table) {
                $table->index(
                    ['student_id', 'type', 'status', 'updated_at'],
                    'quiz_sessions_student_type_status_updated_idx',
                );
            });
        }

        if ($this->hasColumns('session_participants', ['student_id', 'status', 'updated_at'])) {
            Schema::table('session_participants', function (Blueprint $table) {
                $table->index(
                    ['student_id', 'status', 'updated_at'],
                    'session_participants_student_status_updated_idx',
                );
            });
        }

        if ($this->hasColumns('questions', ['quiz_session_id'])) {
            Schema::table('questions', function (Blueprint $table) {
                $table->index('quiz_session_id', 'questions_quiz_session_id_idx');
            });
        }

        if ($this->hasColumns('questions', ['quiz_id'])) {
            Schema::table('questions', function (Blueprint $table) {
                $table->index('quiz_id', 'questions_quiz_id_idx');
            });
        }
    }

    public function down(): void
    {
        if ($this->hasColumns('quiz_sessions', ['student_id', 'type', 'status', 'updated_at'])) {
            Schema::table('quiz_sessions', function (Blueprint $table) {
                $table->dropIndex('quiz_sessions_student_type_status_updated_idx');
            });
        }

        if ($this->hasColumns('session_participants', ['student_id', 'status', 'updated_at'])) {
            Schema::table('session_participants', function (Blueprint $table) {
                $table->dropIndex('session_participants_student_status_updated_idx');
            });
        }

        if ($this->hasColumns('questions', ['quiz_session_id'])) {
            Schema::table('questions', function (Blueprint $table) {
                $table->dropIndex('questions_quiz_session_id_idx');
            });
        }

        if ($this->hasColumns('questions', ['quiz_id'])) {
            Schema::table('questions', function (Blueprint $table) {
                $table->dropIndex('questions_quiz_id_idx');
            });
        }
    }

    private function hasColumns(string $table, array $columns): bool
    {
        if (! Schema::hasTable($table)) {
            return false;
        }

        foreach ($columns as $column) {
            if (! Schema::hasColumn($table, $column)) {
                return false;
            }
        }

        return true;
    }
};
