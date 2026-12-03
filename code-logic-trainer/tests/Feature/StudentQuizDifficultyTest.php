<?php

use App\Models\QuizSession;
use App\Models\User;
use App\Services\GeminiQuizService;
use App\Services\QuizGeneratorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('student dashboard renders difficulty choices for topic and PDF quizzes', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);

    $this->actingAs($student)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee('id="topic-difficulty-expert"', false)
        ->assertSee('id="document-difficulty-expert"', false);
});

test('topic quiz difficulty defaults to intermediate and appears on play results and history', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    $generatedQuestion = [
        'question_text' => 'Which value is correct?',
        'options' => ['A. Correct', 'B. Incorrect', 'C. Other', 'D. None'],
        'correct_answer' => 'A. Correct',
        'explanation' => 'Correct is the expected value.',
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
    expect($session->difficulty)->toBe('intermediate');

    $this->get(route('student.play', $session))
        ->assertOk()
        ->assertSee('Intermediate difficulty');

    $session->update(['status' => 'completed']);
    $this->get(route('student.results', $session))
        ->assertOk()
        ->assertSee('Intermediate difficulty');

    $this->get(route('student.history', ['difficulty' => 'intermediate']))
        ->assertOk()
        ->assertSee('Intermediate difficulty')
        ->assertSee('All difficulties');
});

test('topic quiz generation rejects difficulty values outside the supported enum', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);

    $this->mock(GeminiQuizService::class);
    $this->mock(QuizGeneratorService::class, function ($mock) {
        $mock->shouldNotReceive('generateStudentQuiz');
    });

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate'), [
            'language' => 'PHP',
            'topic' => 'Arrays',
            'difficulty' => 'master',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('difficulty');

    expect(QuizSession::query()->count())->toBe(0);
});

test('document quiz generation rejects difficulty values outside the supported enum', function () {
    Storage::fake('local');
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);

    $this->mock(GeminiQuizService::class, function ($mock) {
        $mock->shouldNotReceive('extractPdfText');
    });
    $this->mock(QuizGeneratorService::class, function ($mock) {
        $mock->shouldNotReceive('generateDocumentQuizFromText');
    });

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate.document'), [
            'pdf' => UploadedFile::fake()->createWithContent('course.pdf', "%PDF-1.4\n%%EOF"),
            'title' => 'Arrays',
            'language' => 'PHP',
            'quiz_format' => 'multiple_choice',
            'difficulty' => 'master',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('difficulty');

    expect(QuizSession::query()->count())->toBe(0);
});

test('document quiz generation passes the selected difficulty and persists blank-answer metadata', function () {
    Storage::fake('local');
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    $question = [
        'question_text' => 'Which keyword declares a constant? _____',
        'options' => [],
        'question_type' => 'fill_in_the_blank',
        'correct_answer' => 'const',
        'accepted_answers' => ['CONST'],
        'case_sensitive' => false,
        'explanation' => 'The const keyword declares a constant.',
        'needs_review' => false,
    ];

    $this->mock(GeminiQuizService::class, function ($mock) {
        $mock->shouldReceive('extractPdfText')->once()->andReturn('Lesson notes about constants.');
    });
    $this->mock(QuizGeneratorService::class, function ($mock) use ($question) {
        $mock->shouldReceive('generateDocumentQuizFromText')
            ->once()
            ->with(
                'Lesson notes about constants.',
                1,
                'fill_in_the_blank',
                Mockery::type('string'),
                false,
                'expert',
            )
            ->andReturn([$question]);
    });

    $this->actingAs($student)
        ->postJson(route('student.quiz.generate.document'), [
            'pdf' => UploadedFile::fake()->createWithContent('course.pdf', "%PDF-1.4\n%%EOF"),
            'title' => 'Constants',
            'language' => 'PHP',
            'count' => 1,
            'quiz_format' => 'fill_in_the_blank',
            'difficulty' => 'expert',
        ])
        ->assertOk();

    $session = QuizSession::query()->firstOrFail();
    $savedQuestion = $session->questions()->firstOrFail();
    expect($session->difficulty)->toBe('expert')
        ->and($session->quiz_format)->toBe('fill_in_the_blank')
        ->and($savedQuestion->case_sensitive)->toBeFalse()
        ->and($savedQuestion->accepted_answers)->toBe(['CONST']);
});

test('history difficulty filters only return matching self-study attempts', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);

    foreach (['beginner', 'expert'] as $difficulty) {
        $session = QuizSession::create([
            'student_id' => $student->id,
            'language' => 'PHP',
            'topic' => ucfirst($difficulty).' arrays',
            'difficulty' => $difficulty,
            'status' => 'completed',
            'type' => 'self_study',
            'score' => 1,
        ]);
        $session->questions()->create([
            'question_text' => 'Which value is correct?',
            'options' => ['A. Correct', 'B. Incorrect'],
            'correct_answer' => 'A. Correct',
            'explanation' => 'Correct is expected.',
        ]);
    }

    $this->actingAs($student)
        ->get(route('student.history', ['difficulty' => 'expert']))
        ->assertOk()
        ->assertSee('Expert arrays')
        ->assertSee('Expert difficulty')
        ->assertDontSee('Beginner arrays');
});
