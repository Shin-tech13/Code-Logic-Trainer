<?php

namespace Database\Seeders;

use App\Models\QuizSession;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class E2EStudentSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The E2E student seeder is only available in local or testing environments.');
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('The E2E student seeder requires a local SQLite database.');
        }

        $email = env('E2E_STUDENT_EMAIL');
        $password = env('E2E_STUDENT_PASSWORD');

        if (! is_string($email) || $email === '' || ! is_string($password) || $password === '') {
            throw new RuntimeException('Set E2E_STUDENT_EMAIL and E2E_STUDENT_PASSWORD in .env.e2e.');
        }

        $student = User::query()->where('email', $email)->first();
        if (! $student) {
            $student = User::factory()->create([
                'name' => 'E2E Test Student',
                'email' => $email,
            ]);
        }

        $student->forceFill([
            'password' => Hash::make($password),
            'role' => User::ROLE_STUDENT,
            'account_status' => 'approved',
            'is_whitelisted' => true,
        ])->save();

        $active = QuizSession::query()->updateOrCreate(
            [
                'student_id' => $student->id,
                'type' => 'self_study',
                'topic' => 'E2E Arrays',
            ],
            [
                'language' => 'PHP',
                'quiz_format' => 'multiple_choice',
                'difficulty' => 'intermediate',
                'score' => 0,
                'status' => 'active',
            ],
        );
        $active->questions()->delete();
        $activeQuestion = $active->questions()->create([
            'question_text' => 'Which value is stored at index zero?',
            'options' => ['A. 7', 'B. 9', 'C. 12', 'D. 0'],
            'correct_answer' => 'A. 7',
            'explanation' => 'Index zero refers to the first array value.',
        ]);
        $active->update(['answers' => [(string) $activeQuestion->id => '']]);

        $completed = QuizSession::query()->updateOrCreate(
            [
                'student_id' => $student->id,
                'type' => 'self_study',
                'topic' => 'E2E Loops',
            ],
            [
                'language' => 'PHP',
                'quiz_format' => 'multiple_choice',
                'difficulty' => 'intermediate',
                'score' => 1,
                'node_earned' => 50,
                'status' => 'completed',
            ],
        );
        $completed->questions()->delete();
        $completedQuestion = $completed->questions()->create([
            'question_text' => 'How many times does this loop run?',
            'options' => ['A. Once', 'B. Twice', 'C. Three times', 'D. Never'],
            'correct_answer' => 'C. Three times',
            'explanation' => 'The loop visits values zero, one, and two.',
        ]);
        $completed->update([
            'answers' => [(string) $completedQuestion->id => 'C. Three times'],
        ]);
    }
}
