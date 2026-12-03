<?php

use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\SessionParticipant;
use App\Models\User;
use App\Models\WhitelistedStudent;
use App\Services\GeminiQuizService;
use App\Services\QuizGeneratorService;
use App\Support\QuestionTimer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('question timer normalization defaults empty and non-positive values and clamps high values', function () {
    expect(QuestionTimer::normalize(null))->toBe(30)
        ->and(QuestionTimer::normalize(''))->toBe(30)
        ->and(QuestionTimer::normalize('0'))->toBe(30)
        ->and(QuestionTimer::normalize('-4'))->toBe(30)
        ->and(QuestionTimer::normalize('1'))->toBe(1)
        ->and(QuestionTimer::normalize('100'))->toBe(100)
        ->and(QuestionTimer::normalize('105'))->toBe(100)
        ->and(QuestionTimer::normalize('999'))->toBe(100);
});

test('timer values default to thirty seconds while student sessions have no timer', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['is_whitelisted' => true]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Default timer quiz',
        'question_count' => 1,
        'status' => 'ready',
    ]);
    $session = QuizSession::create([
        'student_id' => $student->id,
        'language' => 'PHP',
        'topic' => 'Arrays',
    ]);

    expect((int) DB::table('quizzes')->where('id', $quiz->id)->value('seconds_per_question'))->toBe(30)
        ->and((int) DB::table('quiz_sessions')->where('id', $session->id)->value('seconds_per_question'))->toBe(30)
        ->and($session->fresh()->timer_enabled)->toBeFalse();
});

test('student topic quiz saves the normalized timer and renders that countdown', function () {
    $student = User::factory()->create(['is_whitelisted' => true]);
    $generatedQuestion = [
        'question_text' => 'Which value is true?',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'A is true.',
    ];

    $this->mock(GeminiQuizService::class);
    $this->mock(QuizGeneratorService::class, function ($mock) use ($generatedQuestion) {
        $mock->shouldReceive('generateStudentQuiz')
            ->once()
            ->with('PHP', 'Arrays', 10, 'intermediate', 'multiple_choice')
            ->andReturn([$generatedQuestion]);
    });

    $response = $this->actingAs($student)
        ->postJson(route('student.quiz.generate'), [
            'language' => 'PHP',
            'topic' => 'Arrays',
            'seconds_per_question' => '105',
            'timer_enabled' => '1',
        ])
        ->assertOk()
        ->assertJsonPath('seconds_per_question', 100);

    $session = QuizSession::query()->firstOrFail();
    expect($session->seconds_per_question)->toBe(100)
        ->and($session->timer_enabled)->toBeTrue();

    $this->get(route('student.play', $session))
        ->assertOk()
        ->assertSee('01:40');
});

test('student topic quiz has no time limit by default', function () {
    $student = User::factory()->create(['is_whitelisted' => true]);
    $generatedQuestion = [
        'question_text' => 'Which value is true?',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'A is true.',
    ];

    $this->mock(GeminiQuizService::class);
    $this->mock(QuizGeneratorService::class, function ($mock) use ($generatedQuestion) {
        $mock->shouldReceive('generateStudentQuiz')
            ->once()
            ->with('PHP', 'Arrays', 10, 'intermediate', 'multiple_choice')
            ->andReturn([$generatedQuestion]);
    });

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate'), [
            'language' => 'PHP',
            'topic' => 'Arrays',
        ])
        ->assertOk();

    $session = QuizSession::query()->firstOrFail();
    expect($session->timer_enabled)->toBeFalse()
        ->and($session->seconds_per_question)->toBe(30);

    $this->get(route('student.play', $session))
        ->assertOk()
        ->assertSee('No time limit');
});

test('professor quiz and waiting live-session timer settings normalize before saving', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create([
        'is_whitelisted' => true,
        'personal_email' => 'timer-student@example.test',
    ]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Timed quiz',
        'question_count' => 1,
        'status' => 'ready',
    ]);
    $quiz->questions()->create([
        'question_text' => 'Which value is true?',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'A is true.',
    ]);
    WhitelistedStudent::create([
        'professor_id' => $professor->id,
        'name' => 'Timer Student',
        'email' => 'timer-student@example.test',
        'status' => 'active',
    ]);

    $this->actingAs($professor)
        ->patch(route('professor.quizzes.settings.update', $quiz), [
            'seconds_per_question' => '105',
        ])
        ->assertRedirect();

    expect($quiz->fresh()->seconds_per_question)->toBe(100);

    $this->post(route('professor.sessions.launch', $quiz))
        ->assertRedirect();

    $session = QuizSession::query()->where('quiz_id', $quiz->id)->firstOrFail();
    expect($session->seconds_per_question)->toBe(100);

    $this->patch(route('professor.sessions.timer.update', $session), [
        'seconds_per_question' => '-5',
    ])->assertRedirect();

    expect($session->fresh()->seconds_per_question)->toBe(30);

    $session->update(['status' => 'in_progress']);
    $this->patch(route('professor.sessions.timer.update', $session), [
        'seconds_per_question' => '30',
    ])->assertStatus(409);

    expect($session->fresh()->seconds_per_question)->toBe(30);

    SessionParticipant::create([
        'quiz_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'joined',
    ]);

    $this->actingAs($student)
        ->get(route('student.live.take', $session))
        ->assertOk()
        ->assertSee('00:30')
        ->assertSee('Correct-answer Points')
        ->assertSee('Potential NODE this session')
        ->assertSee('Choose an answer, then choose it again to lock it in.')
        ->assertSee('role="progressbar"', false);
});

test('a professor can disable the timer without making a description required', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Optional timer quiz',
        'description' => 'Keep this description.',
        'question_count' => 1,
        'status' => 'ready',
    ]);

    $this->actingAs($professor)
        ->patch(route('professor.quizzes.settings.update', $quiz), [
            'timer_enabled' => '0',
        ])
        ->assertRedirect();

    expect($quiz->fresh()->timer_enabled)->toBeFalse()
        ->and($quiz->fresh()->description)->toBe('Keep this description.')
        ->and($quiz->fresh()->seconds_per_question)->toBe(30);
});
