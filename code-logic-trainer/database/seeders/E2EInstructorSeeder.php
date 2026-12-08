<?php

namespace Database\Seeders;

use App\Models\Classroom;
use App\Models\QuestionReport;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\SessionParticipant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class E2EInstructorSeeder extends Seeder
{
    private const INSTRUCTOR_EMAIL = 'e2e-instructor@code-logic-trainer.test';

    private const QUIZ_TITLE = 'E2E Instructor Analytics Quiz';

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The E2E instructor seeder is only available in local or testing environments.');
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('The E2E instructor seeder requires a local SQLite database.');
        }

        $studentEmail = env('E2E_STUDENT_EMAIL');
        $password = env('E2E_STUDENT_PASSWORD');

        if (! is_string($studentEmail) || $studentEmail === '' || ! is_string($password) || $password === '') {
            throw new RuntimeException('Set the E2E student credentials in .env.e2e before seeding the instructor.');
        }

        $instructor = User::query()->where('email', self::INSTRUCTOR_EMAIL)->first();
        if ($instructor?->isSuperAdmin()) {
            throw new RuntimeException('The E2E instructor email is reserved for a test instructor account.');
        }

        $instructor ??= User::factory()->create([
            'name' => 'E2E Test Instructor',
            'email' => self::INSTRUCTOR_EMAIL,
        ]);
        $hashedPassword = Hash::make($password);
        $instructor->forceFill([
            'name' => 'E2E Test Instructor',
            'password' => $hashedPassword,
            'role' => User::ROLE_PROFESSOR,
            'account_status' => 'approved',
            'is_whitelisted' => false,
        ])->save();

        $students = collect();
        for ($number = 1; $number <= 6; $number++) {
            $email = $number === 1
                ? $studentEmail
                : "e2e-analytics-student-{$number}@example.test";
            $name = $number === 1
                ? 'E2E Test Student'
                : "E2E Analytics Student {$number}";

            $student = User::query()->where('email', $email)->first();
            if (! $student) {
                $student = User::factory()->create([
                    'name' => $name,
                    'email' => $email,
                ]);
            }

            $student->forceFill([
                'name' => $name,
                'personal_email' => $email,
                'password' => $hashedPassword,
                'role' => User::ROLE_STUDENT,
                'account_status' => 'approved',
                'is_whitelisted' => true,
            ])->save();
            $students->push($student);
        }

        $classroom = Classroom::query()->updateOrCreate(
            [
                'professor_id' => $instructor->id,
                'title' => 'E2E Instructor Class',
            ],
            [
                'class_code' => 'E2E-'.$instructor->id,
                'description' => 'Local browser-test roster.',
            ],
        );

        foreach ($students as $student) {
            $student->enrolledClassrooms()->syncWithoutDetaching([$classroom->id]);
        }

        $quiz = Quiz::query()->updateOrCreate(
            [
                'professor_id' => $instructor->id,
                'title' => self::QUIZ_TITLE,
            ],
            [
                'description' => 'Seeded only for local instructor workflow tests.',
                'question_count' => 2,
                'seconds_per_question' => 30,
                'timer_enabled' => true,
                'language' => 'PHP',
                'dart_mode' => null,
                'status' => 'ready',
                'quiz_format' => 'multiple_choice',
            ],
        );
        $quiz->questions()->delete();

        $hardQuestion = $quiz->questions()->create([
            'question_text' => 'Which value does the loop leave in total?',
            'options' => ['A. 42', 'B. 40', 'C. 44', 'D. 21'],
            'correct_answer' => 'A. 42',
            'question_type' => 'multiple_choice',
            'explanation' => 'Add each value before checking the loop condition.',
            'needs_review' => true,
        ]);
        $steadyQuestion = $quiz->questions()->create([
            'question_text' => 'How many times does the loop run?',
            'options' => ['A. Once', 'B. Twice', 'C. Three times', 'D. Never'],
            'correct_answer' => 'C. Three times',
            'question_type' => 'multiple_choice',
            'explanation' => 'The loop visits zero, one, and two.',
            'needs_review' => false,
        ]);

        $analyticsSession = QuizSession::query()->updateOrCreate(
            ['quiz_code' => 'E2E301'],
            [
                'student_id' => null,
                'quiz_id' => $quiz->id,
                'professor_id' => $instructor->id,
                'language' => 'PHP',
                'topic' => null,
                'score' => 0,
                'seconds_per_question' => 30,
                'timer_enabled' => true,
                'dart_mode' => null,
                'status' => 'completed',
                'type' => 'live',
                'started_at' => now()->subMinutes(20),
                'quiz_format' => 'multiple_choice',
                'is_make_up' => false,
                'roster_mode' => 'saved_class',
                'classroom_id' => $classroom->id,
            ],
        );
        $analyticsSession->participants()->delete();
        $completedParticipants = collect();

        foreach ($students->take(5)->values() as $index => $student) {
            $answers = [
                (string) $hardQuestion->id => $index === 2 ? 'A. 42' : 'B. 40',
                (string) $steadyQuestion->id => $index === 0 ? 'A. Once' : 'C. Three times',
            ];
            $score = (int) $hardQuestion->isCorrectAnswer($answers[(string) $hardQuestion->id] ?? null)
                + (int) $steadyQuestion->isCorrectAnswer($answers[(string) $steadyQuestion->id] ?? null);

            $participant = $analyticsSession->participants()->create([
                'student_id' => $student->id,
                'status' => 'completed',
                'score' => $score,
                'joined_at' => now()->subMinutes(18 - $index),
                'started_at' => now()->subMinutes(17 - $index),
                'last_active_at' => now()->subMinutes(14 - $index),
                'submitted_at' => now()->subMinutes(13 - $index),
                'answers' => $answers,
                'tab_switch_count' => 0,
            ]);
            $completedParticipants->push($participant);
        }

        $analyticsSession->participants()->create([
            'student_id' => $students[5]->id,
            'status' => 'waiting',
            'score' => 0,
            'joined_at' => now()->subMinutes(10),
            'answers' => [],
            'tab_switch_count' => 0,
        ]);

        $testStudent = $students->first();
        $testParticipant = $completedParticipants->first();
        QuestionReport::query()
            ->where('reporter_user_id', $testStudent->id)
            ->where('quiz_id', $quiz->id)
            ->where('details', 'Local test report for instructor review.')
            ->delete();
        QuestionReport::query()->updateOrCreate(
            [
                'reporter_user_id' => $testStudent->id,
                'attempt_type' => 'live',
                'attempt_id' => $testParticipant->id,
                'reported_question_id' => $hardQuestion->id,
            ],
            [
                'quiz_id' => $quiz->id,
                'question_id' => $hardQuestion->id,
                'question_text_snapshot' => $hardQuestion->question_text,
                'correct_answer_snapshot' => $hardQuestion->correct_answer,
                'options_snapshot' => $hardQuestion->options,
                'selected_answer_snapshot' => 'B. 40',
                'reason' => 'ambiguous',
                'details' => 'Local test report for instructor review.',
                'status' => 'resolved',
                'resolved_at' => now()->subMinutes(5),
                'resolved_by' => $instructor->id,
            ],
        );

        $lobbySession = QuizSession::query()->updateOrCreate(
            ['quiz_code' => 'E2E302'],
            [
                'student_id' => null,
                'quiz_id' => $quiz->id,
                'professor_id' => $instructor->id,
                'language' => 'PHP',
                'topic' => null,
                'score' => 0,
                'seconds_per_question' => 30,
                'timer_enabled' => true,
                'dart_mode' => null,
                'status' => 'waiting',
                'type' => 'live',
                'started_at' => null,
                'quiz_format' => 'multiple_choice',
                'is_make_up' => false,
                'roster_mode' => 'saved_class',
                'classroom_id' => $classroom->id,
            ],
        );
        $lobbySession->participants()->delete();
        $lobbySession->participants()->create([
            'student_id' => $testStudent->id,
            'status' => 'in_progress',
            'score' => 0,
            'joined_at' => now()->subMinutes(3),
            'started_at' => now()->subMinutes(2),
            'last_active_at' => now(),
            'answers' => [],
            'tab_switch_count' => 2,
            'last_tab_switch_at' => now()->subMinute(),
            'last_tab_switch_reason' => 'Tab switch / window blur detected',
        ]);
        $lobbySession->participants()->create([
            'student_id' => $students[1]->id,
            'status' => 'waiting',
            'score' => 0,
            'joined_at' => now()->subMinute(),
            'answers' => [],
            'tab_switch_count' => 0,
        ]);
    }
}
