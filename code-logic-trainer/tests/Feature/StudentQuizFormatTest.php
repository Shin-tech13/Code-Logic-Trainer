<?php

use App\Models\QuizSession;
use App\Models\User;
use App\Services\GeminiQuizService;
use App\Services\QuizGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('topic quiz format is selectable on the dashboard', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);

    $this->actingAs($student)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee('id="topic-format-multiple-choice"', false)
        ->assertSee('id="topic-format-fill-blank"', false)
        ->assertSee('student-quiz-format', false);
});

test('topic quiz saves and renders the selected fill-in-the-blank format', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    $question = [
        'question_text' => 'Which keyword declares a constant? _____',
        'options' => [],
        'question_type' => 'fill_in_the_blank',
        'correct_answer' => 'const',
        'accepted_answers' => ['CONST', 'teacherOnlyAlias'],
        'case_sensitive' => false,
        'explanation' => 'The const keyword declares a constant.',
    ];

    $this->mock(GeminiQuizService::class);
    $this->mock(QuizGeneratorService::class, function ($mock) use ($question) {
        $mock->shouldReceive('generateStudentQuiz')
            ->once()
            ->with('PHP', 'Constants', 10, 'intermediate', 'fill_in_the_blank')
            ->andReturn([$question]);
    });

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate'), [
            'language' => 'PHP',
            'topic' => 'Constants',
            'quiz_format' => 'fill_in_the_blank',
        ])
        ->assertOk();

    $session = QuizSession::query()->firstOrFail();
    expect($session->quiz_format)->toBe('fill_in_the_blank')
        ->and($session->questions()->firstOrFail()->question_type)->toBe('fill_in_the_blank');

    $this->get(route('student.play', $session))
        ->assertOk()
        ->assertSee('Type your answer')
        ->assertSee('data-question-type="fill_in_the_blank"', false)
        ->assertDontSee('teacherOnlyAlias')
        ->assertDontSee('accepted_answers');
});

test('topic quiz rejects unsupported formats before generation', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);

    $this->mock(GeminiQuizService::class);
    $this->mock(QuizGeneratorService::class, function ($mock) {
        $mock->shouldNotReceive('generateStudentQuiz');
    });

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate'), [
            'language' => 'PHP',
            'topic' => 'Constants',
            'quiz_format' => 'essay',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('quiz_format');
});

test('answer selector mode is rejected for topic fill-in-the-blank quizzes', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);

    $this->mock(GeminiQuizService::class);
    $this->mock(QuizGeneratorService::class, function ($mock) {
        $mock->shouldNotReceive('generateStudentQuiz');
    });

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate'), [
            'language' => 'PHP',
            'topic' => 'Constants',
            'quiz_format' => 'fill_in_the_blank',
            'dart_mode' => 'answer_selector',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('dart_mode');
});
