<?php

use App\Models\AnalyticsEvent;
use App\Models\Classroom;
use App\Models\CodeChallenge;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\SessionParticipant;
use App\Models\User;
use App\Services\AnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function makeAnalyticsLayerReport(User $professor, int $cohortSize): array
{
    $classroom = Classroom::create([
        'professor_id' => $professor->id,
        'title' => 'Analytics cohort',
        'class_code' => 'AN-'.str_pad((string) $cohortSize, 4, '0', STR_PAD_LEFT),
    ]);
    $students = User::factory()->count($cohortSize)->create(['role' => 'student']);
    $classroom->students()->attach($students->modelKeys());
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Cohort assessment',
        'question_count' => 1,
        'status' => 'ready',
    ]);
    $question = $quiz->questions()->create([
        'question_text' => 'Which option is correct?',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'Option A is correct.',
    ]);
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'completed',
        'type' => 'live',
        'quiz_code' => 'QZ-'.str_pad((string) $cohortSize, 4, '0', STR_PAD_LEFT),
    ]);

    foreach ($students as $index => $student) {
        $answer = $index < 3 ? 'A' : 'B';
        SessionParticipant::create([
            'quiz_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => 'completed',
            'score' => $answer === 'A' ? 1 : 0,
            'joined_at' => now()->subMinutes($index),
            'answers' => [(string) $question->id => $answer],
        ]);
        $selfStudy = QuizSession::create([
            'student_id' => $student->id,
            'language' => 'PHP',
            'topic' => 'Loops',
            'score' => $index < 3 ? 1 : 0,
            'status' => 'completed',
            'type' => 'self_study',
        ]);
        $selfStudy->questions()->create([
            'question_text' => 'Loop diagnostic',
            'options' => ['A', 'B'],
            'correct_answer' => 'A',
            'explanation' => 'Loop explanation.',
        ]);
    }

    return [$quiz, $question, $students, $classroom];
}

it('masks question breakdowns below five and reveals them at the cohort threshold', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    [$quiz, $question, , $smallClass] = makeAnalyticsLayerReport($professor, 4);

    $report = app(AnalyticsService::class)->professorReport($professor, $quiz, ['class_id' => $smallClass->id]);
    expect($report['questions'][0]['suppressed'])->toBeTrue()
        ->and($report['questions'][0]['accuracy'])->toBeNull()
        ->and($report['score_distribution_suppressed'])->toBeTrue()
        ->and($report['topic_mastery'][0]['suppressed'])->toBeTrue()
        ->and($report['topic_mastery'][0]['accuracy'])->toBeNull()
        ->and($report['attention']['follow_up_suppressed'])->toBeTrue()
        ->and($report['attention']['students_to_follow_up'])->toBeEmpty();

    [$thresholdQuiz, , , $thresholdClass] = makeAnalyticsLayerReport($professor, 5);
    $thresholdReport = app(AnalyticsService::class)->professorReport($professor, $thresholdQuiz, ['class_id' => $thresholdClass->id]);
    expect($thresholdReport['questions'][0]['suppressed'])->toBeFalse()
        ->and($thresholdReport['questions'][0]['accuracy'])->toBe(60.0)
        ->and($thresholdReport['score_distribution_suppressed'])->toBeFalse()
        ->and($thresholdReport['topic_mastery'][0]['suppressed'])->toBeFalse()
        ->and($thresholdReport['topic_mastery'][0]['accuracy'])->toBe(60.0)
        ->and($thresholdReport['attention']['follow_up_suppressed'])->toBeFalse()
        ->and($thresholdReport['participation']['completed'])->toBe(5);
});

it('shows per-student improvement areas and distinct mastery levels', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    [$quiz, , $students, $classroom] = makeAnalyticsLayerReport($professor, 5);

    $report = app(AnalyticsService::class)->professorReport($professor, $quiz, [
        'class_id' => $classroom->id,
    ]);
    $breakdown = $report['student_breakdown']->keyBy('student_id');

    expect($breakdown[$students[0]->id]['what_to_improve'])->toBe('None')
        ->and($breakdown[$students[4]->id]['what_to_improve'])->toContain('Q1:')
        ->and($breakdown[$students[0]->id]['knowledge_level_key'])->toBe('advanced')
        ->and($breakdown[$students[4]->id]['knowledge_level_key'])->toBe('needs_improvement')
        ->and($report['student_level_counts']['advanced'])->toBe(3)
        ->and($report['student_level_counts']['needs_improvement'])->toBe(2);
});

it('counts distinct students rather than repeated attempts for privacy thresholds', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    [$quiz, $question, $students, $classroom] = makeAnalyticsLayerReport($professor, 1);
    $student = $students->first();

    for ($index = 1; $index <= 4; $index++) {
        $session = QuizSession::create([
            'quiz_id' => $quiz->id,
            'professor_id' => $professor->id,
            'status' => 'completed',
            'type' => 'live',
            'quiz_code' => 'QZ-REP'.$index,
        ]);
        SessionParticipant::create([
            'quiz_session_id' => $session->id,
            'student_id' => $student->id,
            'status' => 'completed',
            'score' => 1,
            'joined_at' => now(),
            'answers' => [(string) $question->id => 'A'],
        ]);
    }

    $report = app(AnalyticsService::class)->professorReport($professor, $quiz, ['class_id' => $classroom->id]);
    expect($report['participation']['completed'])->toBe(5)
        ->and($report['questions'][0]['suppressed'])->toBeTrue()
        ->and($report['score_distribution_suppressed'])->toBeTrue();
});

it('restricts professor reports and CSV exports to the quiz owner', function () {
    $owner = User::factory()->create(['role' => 'professor']);
    $otherProfessor = User::factory()->create(['role' => 'professor']);
    [$quiz, , , $classroom] = makeAnalyticsLayerReport($owner, 5);

    $this->actingAs($otherProfessor)
        ->get(route('professor.analytics.show', $quiz))
        ->assertForbidden();

    $this->actingAs($owner)
        ->get(route('professor.analytics.show', $quiz))
        ->assertOk()
        ->assertSee('Question-level diagnostics');

    $export = $this->get(route('professor.analytics.export', ['quiz' => $quiz->id, 'class_id' => $classroom->id]))
        ->assertOk();
    ob_start();
    $export->baseResponse->sendContent();
    $csv = ob_get_clean();
    expect($csv)->toContain('Score distribution', 'Most chosen distractor');

    $this->get(route('professor.analytics.export', ['quiz' => $quiz->id, 'class_id' => 99999]))
        ->assertNotFound();
});

it('shows only the signed-in student progress data and handles the empty state', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    $otherStudent = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    $professor = User::factory()->create(['role' => 'professor']);
    [$quiz] = makeAnalyticsLayerReport($professor, 1);

    $this->actingAs($student)
        ->get(route('student.progress'))
        ->assertOk()
        ->assertSee('student-progress-page', false)
        ->assertSee('Complete a quiz or run a coding challenge')
        ->assertSee('Just getting started')
        ->assertDontSee('Needs More Improvement')
        ->assertDontSee('0-day streak')
        ->assertSee('Level 1 to Level 2')
        ->assertDontSee('Level unlocks are not configured yet')
        ->assertDontSee('Practice milestones only; no access is locked');

    $this->actingAs($student)
        ->get(route('professor.analytics.show', $quiz))
        ->assertForbidden();

    $attempt = QuizSession::create([
        'student_id' => $student->id,
        'language' => 'PHP',
        'topic' => 'Loops',
        'difficulty' => 'expert',
        'score' => 1,
        'status' => 'completed',
        'type' => 'self_study',
    ]);
    $attempt->questions()->create([
        'question_text' => 'Loop question',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'A is correct.',
    ]);
    AnalyticsEvent::create([
        'user_id' => $student->id,
        'role' => 'student',
        'topic' => 'Loops',
        'language' => 'PHP',
        'event_type' => 'challenge_run',
        'payload' => [
            'concept' => 'Loops',
            'difficulty' => 'beginner',
            'passed' => false,
            'failed_test_category' => 'edge_case_assertion_failure',
        ],
        'occurred_at' => now(),
    ]);

    $this->actingAs($student)
        ->get(route('student.progress'))
        ->assertOk()
        ->assertSee('Loops')
        ->assertSee('Practice weakest topic')
        ->assertSee('Scores by quiz difficulty')
        ->assertSee('100.0% of attempts scored 80%+')
        ->assertSee('Edge case assertion failure');

    $this->get(route('student.history', ['attempt_id' => $attempt->id, 'type' => 'self_study']))
        ->assertOk()
        ->assertSee('id="history-attempt-self_study-'.$attempt->id.'"', false)
        ->assertSee('open', false);

    expect(AnalyticsEvent::query()->where('user_id', $otherStudent->id)->count())->toBe(0);
});

it('scopes professor student summaries to live quizzes they own and students they manage', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $otherProfessor = User::factory()->create(['role' => 'professor']);
    [$ownedQuiz, , $students] = makeAnalyticsLayerReport($professor, 1);
    $student = $students->first();

    $foreignQuiz = Quiz::create([
        'professor_id' => $otherProfessor->id,
        'title' => 'Foreign assessment',
        'question_count' => 1,
        'status' => 'ready',
    ]);
    $foreignQuestion = $foreignQuiz->questions()->create([
        'question_text' => 'Foreign quiz question',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'Foreign explanation.',
    ]);
    $foreignSession = QuizSession::create([
        'quiz_id' => $foreignQuiz->id,
        'professor_id' => $otherProfessor->id,
        'status' => 'completed',
        'type' => 'live',
        'quiz_code' => 'FOREIGN-1',
    ]);
    SessionParticipant::create([
        'quiz_session_id' => $foreignSession->id,
        'student_id' => $student->id,
        'status' => 'completed',
        'score' => 0,
        'joined_at' => now(),
        'answers' => [(string) $foreignQuestion->id => 'B'],
    ]);

    $this->actingAs($otherProfessor)
        ->get(route('professor.students.summary', $student))
        ->assertForbidden();

    $this->actingAs($professor)
        ->get(route('professor.students.summary', $student))
        ->assertOk()
        ->assertSee($ownedQuiz->title)
        ->assertDontSee($foreignQuiz->title)
        ->assertDontSee('Foreign explanation.');

    $progress = app(AnalyticsService::class)->studentProgress(
        $student,
        includeMissedTopics: true,
        professor: $professor,
    );
    expect($progress['total_attempts'])->toBe(1)
        ->and($progress['attempts']->pluck('label')->all())->toBe([$ownedQuiz->title])
        ->and($progress['mastery']->pluck('topic')->all())->toBe([$ownedQuiz->title]);
});

it('builds student milestones, weekly comparison, and activity from completed attempts', function () {
    $student = User::factory()->create([
        'role' => 'student',
        'is_whitelisted' => true,
        'node_balance' => 220,
        'quiz_streak' => 3,
    ]);

    $makeAttempt = function (string $topic, int $correct, Carbon $completedAt) use ($student): QuizSession {
        $attempt = QuizSession::create([
            'student_id' => $student->id,
            'language' => 'PHP',
            'topic' => $topic,
            'score' => $correct,
            'status' => 'completed',
            'type' => 'self_study',
            'updated_at' => $completedAt,
            'created_at' => $completedAt,
        ]);
        $answers = [];

        for ($index = 0; $index < 10; $index++) {
            $question = $attempt->questions()->create([
                'question_text' => 'Question '.($index + 1),
                'options' => ['A', 'B'],
                'correct_answer' => 'A',
                'explanation' => 'A is correct.',
            ]);
            $answers[(string) $question->id] = $index < $correct ? 'A' : 'B';
        }

        DB::table('quiz_sessions')
            ->where('id', $attempt->id)
            ->update([
                'answers' => json_encode($answers),
                'updated_at' => $completedAt,
            ]);

        return $attempt;
    };

    $makeAttempt('Loops', 5, now()->subDays(10));
    $makeAttempt('Arrays', 10, now()->subDays(2));

    $this->actingAs($student)
        ->get(route('student.progress'))
        ->assertOk()
        ->assertSee('Level <span x-text="displayedLevel">2</span> · Apprentice', false)
        ->assertSee('Apprentice')
        ->assertSee('You vs. last week')
        ->assertSee('+50.0 pts')
        ->assertSee('10 correct in a row')
        ->assertSee('Practice activity')
        ->assertSee('Take 1 more quiz to make the direction clearer')
        ->assertDontSee('Needs More Improvement');

    $progress = app(AnalyticsService::class)->studentProgress($student);

    expect($progress['activity_heatmap'])->toHaveCount(84)
        ->and($progress['weekly_comparison']['current_quizzes'])->toBe(1)
        ->and($progress['weekly_comparison']['previous_quizzes'])->toBe(1)
        ->and($progress['weekly_comparison']['score_delta'])->toBe(50.0)
        ->and($progress['personal_best']['topic'])->toBe('Arrays')
        ->and($progress['longest_correct_streak'])->toBe(10)
        ->and($progress['milestones']->firstWhere('name', '3-day streak')['complete'])->toBeTrue()
        ->and($progress['milestones']->firstWhere('name', '80% score')['complete'])->toBeTrue()
        ->and($progress['milestones']->firstWhere('name', '10 correct in a row')['complete'])->toBeTrue();
});

it('records telemetry after the response without blocking the request', function () {
    $student = User::factory()->create(['role' => 'student']);

    app(AnalyticsService::class)->record([
        'user_id' => $student->id,
        'role' => $student->role,
        'session_id' => 42,
        'topic' => 'Arrays',
        'language' => 'PHP',
        'event_type' => 'attempt_completed',
        'payload' => ['question_count' => 3],
    ]);

    expect(AnalyticsEvent::query()->count())->toBe(0);
    app()->terminate();

    expect(AnalyticsEvent::query()->count())->toBe(1)
        ->and(AnalyticsEvent::query()->first()->payload['question_count'])->toBe(3);
});

it('records self-study answer and completion events with response-time data', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    $session = QuizSession::create([
        'student_id' => $student->id,
        'language' => 'PHP',
        'topic' => 'Arrays',
        'status' => 'active',
        'type' => 'self_study',
    ]);
    $question = $session->questions()->create([
        'question_text' => 'Pick the correct option.',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'A is correct.',
    ]);

    $this->actingAs($student)
        ->postJson(route('student.quiz.submit', $session), [
            'answers' => [$question->id => 'B'],
            'response_times' => [$question->id => 1250],
        ])
        ->assertOk();
    app()->terminate();

    $answerEvent = AnalyticsEvent::query()->where('event_type', 'answer_submitted')->firstOrFail();
    $completionEvent = AnalyticsEvent::query()->where('event_type', 'attempt_completed')->firstOrFail();
    expect($answerEvent->payload['response_time_ms'])->toBe(1250)
        ->and($answerEvent->payload['selected_option'])->toBe('B')
        ->and($completionEvent->payload['attempt_type'])->toBe('self_study');
});

it('records live answer changes and challenge test-run categories', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    $professor = User::factory()->create(['role' => 'professor']);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Live event quiz',
        'question_count' => 1,
        'status' => 'ready',
    ]);
    $question = $quiz->questions()->create([
        'question_text' => 'Pick one.',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'A is correct.',
    ]);
    $liveSession = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'in_progress',
        'type' => 'live',
        'quiz_code' => 'QZ-EVENTS',
    ]);
    SessionParticipant::create([
        'quiz_session_id' => $liveSession->id,
        'student_id' => $student->id,
        'status' => 'joined',
    ]);

    $this->actingAs($student)
        ->postJson(route('student.live.progress', $liveSession), [
            'question_id' => $question->id,
            'answer' => 'A',
            'response_time_ms' => 1800,
        ])
        ->assertOk();
    app()->terminate();

    $this->postJson(route('student.live.progress', $liveSession), [
        'question_id' => $question->id,
        'answer' => 'B',
        'response_time_ms' => 2400,
    ])->assertOk();
    app()->terminate();

    $challenge = CodeChallenge::create([
        'slug' => 'analytics-challenge',
        'title' => 'Array traversal',
        'description' => 'Return a result for each input value.',
        'difficulty' => 'beginner',
        'function_name' => 'transformValues',
        'starter_code' => '<?php',
        'test_cases' => [['label' => 'sample', 'arguments' => [[1]], 'expected' => [1]]],
        'badge_name' => 'Array badge',
        'is_active' => true,
    ]);
    config([
        'services.code_runner.url' => 'http://127.0.0.1:8090',
        'services.code_runner.token' => str_repeat('test-token-', 4),
    ]);
    Http::fake([
        'http://127.0.0.1:8090/run' => Http::response([
            'passed' => false,
            'results' => [['label' => 'sample', 'passed' => false]],
            'output' => '1 of 1 tests failed.',
        ]),
    ]);

    $this->postJson(route('student.challenges.run', $challenge), ['code' => '<?php'])
        ->assertOk()
        ->assertJsonPath('passed', false);
    app()->terminate();

    expect(AnalyticsEvent::query()->where('event_type', 'answer_changed')->exists())->toBeTrue()
        ->and(AnalyticsEvent::query()->where('event_type', 'challenge_run')->firstOrFail()->payload['failed_test_category'])
        ->toBe('edge_case_assertion_failure');
});
