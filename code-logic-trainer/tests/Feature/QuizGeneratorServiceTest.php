<?php

use App\Exceptions\GroqProviderException;
use App\Exceptions\InvalidQuizOutputException;
use App\Services\QuizGeneratorService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'ai.primary_provider' => 'groq',
        'ai.fallback_provider' => 'gemini',
        'services.gemini.api_key' => null,
    ]);
});

test('student quiz generation sends the configured Groq model', function () {
    config([
        'services.groq.api_key' => 'test-key',
        'services.groq.model' => 'openai/gpt-oss-120b',
    ]);

    $questions = [];
    for ($index = 1; $index <= 5; $index++) {
        $questions[] = [
            'question_text' => "What does this code return for case {$index}?",
            'options' => ['A. 1', 'B. 2', 'C. 3', 'D. 4'],
            'correct_answer' => 'A. 1',
            'explanation' => 'The code returns 1.',
        ];
    }

    Http::fake([
        'api.groq.com/openai/v1/chat/completions' => Http::response([
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode(['questions' => $questions]),
                    ],
                ],
            ],
        ]),
    ]);

    $questions = app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5);

    expect($questions)->toHaveCount(5)
        ->and($questions[0]['correct_answer'])->toBe('A. 1');

    Http::assertSent(fn ($request) => $request['model'] === 'openai/gpt-oss-120b');
    Http::assertSent(fn ($request) => $request['response_format'] === ['type' => 'json_object']);
});

test('topic quiz prompts include the selected difficulty rubric', function () {
    config([
        'services.groq.api_key' => 'test-key',
        'services.groq.model' => 'openai/gpt-oss-120b',
    ]);

    $questions = [];
    for ($index = 1; $index <= 5; $index++) {
        $questions[] = [
            'question_text' => "Question {$index}",
            'options' => ['A. One', 'B. Two', 'C. Three', 'D. Four'],
            'correct_answer' => 'A. One',
            'explanation' => 'One is correct.',
        ];
    }

    Http::fake([
        'api.groq.com/openai/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode(['questions' => $questions])],
            ]],
        ]),
    ]);

    expect(app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5, 'expert'))
        ->toHaveCount(5);

    Http::assertSent(fn ($request) => str_contains(
        $request['messages'][1]['content'],
        'Chosen difficulty: expert',
    ) && str_contains($request['messages'][1]['content'], 'about 20 lines'));
});

test('topic fill-in-the-blank format reaches the provider prompt', function () {
    config([
        'services.groq.api_key' => 'test-key',
        'services.groq.model' => 'openai/gpt-oss-120b',
    ]);

    $questions = [];
    for ($index = 1; $index <= 5; $index++) {
        $questions[] = [
            'question_text' => "Which keyword declares a constant? _____ ({$index})",
            'options' => [],
            'correct_answer' => 'const',
            'accepted_answers' => ['CONST'],
            'case_sensitive' => false,
            'explanation' => 'The const keyword declares a constant.',
        ];
    }

    Http::fake([
        'api.groq.com/openai/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode(['questions' => $questions])],
            ]],
        ]),
    ]);

    expect(app(QuizGeneratorService::class)->generateStudentQuiz(
        'PHP',
        'constants',
        5,
        'intermediate',
        'fill_in_the_blank',
    ))->toHaveCount(5);

    Http::assertSent(fn ($request) => str_contains(
        $request['messages'][1]['content'],
        'Requested format: fill_in_the_blank',
    ) && str_contains($request['messages'][1]['content'], 'exactly one blank'));
});

test('document quiz prompts apply difficulty while grounding questions in source material', function () {
    config([
        'services.groq.api_key' => 'test-key',
        'services.groq.model' => 'openai/gpt-oss-120b',
    ]);

    Http::fake([
        'api.groq.com/openai/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode(['questions' => [[
                    'question_text' => 'Which concept is explained?',
                    'options' => ['A. One', 'B. Two', 'C. Three', 'D. Four'],
                    'correct_answer' => 'A. One',
                    'explanation' => 'The source explains this concept.',
                ]]])],
            ]],
        ]),
    ]);

    expect(app(QuizGeneratorService::class)->generateDocumentQuizFromText(
        'Source material about arrays.',
        1,
        'multiple_choice',
        null,
        false,
        'advanced',
    ))->toHaveCount(1);

    Http::assertSent(fn ($request) => str_contains(
        $request['messages'][1]['content'],
        'Chosen difficulty: advanced',
    ) && str_contains($request['messages'][1]['content'], 'answerable from the supplied source material')
        && str_contains($request['messages'][1]['content'], '<source_material>'));
});

test('student quiz generation accepts a fenced JSON object and validates the question schema', function () {
    config([
        'services.groq.api_key' => 'test-key',
        'services.groq.model' => 'openai/gpt-oss-120b',
    ]);

    $questions = [];
    for ($index = 1; $index <= 5; $index++) {
        $questions[] = [
            'question_text' => "Question {$index}",
            'options' => ['A. First', 'B. Second', 'C. Third', 'D. Fourth'],
            'correct_answer' => 'B. Second',
            'explanation' => 'Second is correct.',
        ];
    }

    Http::fake([
        'api.groq.com/openai/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => "```json\n".json_encode(['questions' => $questions])."\n```"],
            ]],
        ]),
    ]);

    expect(app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5))
        ->toHaveCount(5);
});

test('student quiz generation rejects malformed JSON question data', function () {
    config([
        'services.groq.api_key' => 'test-key',
        'services.groq.model' => 'openai/gpt-oss-120b',
    ]);

    $questions = array_fill(0, 5, [
        'question_text' => 'Incomplete question',
        'options' => ['A. One'],
    ]);

    Http::fake([
        'api.groq.com/openai/v1/chat/completions' => Http::response([
            'choices' => [[
                'message' => ['content' => json_encode(['questions' => $questions])],
            ]],
        ]),
    ]);

    expect(fn () => app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5))
        ->toThrow(InvalidQuizOutputException::class);

    expect(Http::recorded())->toHaveCount(2);
});

test('a rejected Groq model reports how to correct Render configuration', function () {
    config([
        'services.groq.api_key' => 'test-key',
        'services.groq.model' => 'llama-3.1-8b-instant',
    ]);

    Http::fake([
        'api.groq.com/openai/v1/chat/completions' => Http::response([
            'error' => [
                'message' => 'The model does not exist.',
                'code' => 'model_not_found',
            ],
        ], 404),
    ]);

    try {
        app(QuizGeneratorService::class)->generateStudentQuiz('PHP', 'arrays', 5);
        $this->fail('Expected Groq to reject the unavailable model.');
    } catch (GroqProviderException $exception) {
        expect($exception->httpStatus)->toBe(404)
            ->and($exception->providerErrorCode)->toBe('model_not_found');
    }
});
