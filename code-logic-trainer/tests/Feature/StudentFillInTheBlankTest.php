<?php

use App\Exceptions\InvalidQuizOutputException;
use App\Models\Question;
use App\Services\QuizGeneratorService;
use App\Services\QuizQuestionNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

function fillInTheBlankQuestion(
    string $questionText,
    string $answer,
    array $acceptedAnswers = [],
    bool $caseSensitive = false,
): array {
    return [
        'question_text' => $questionText,
        'options' => [],
        'correct_answer' => $answer,
        'accepted_answers' => $acceptedAnswers,
        'case_sensitive' => $caseSensitive,
        'explanation' => 'The source explains this answer.',
        'needs_review' => false,
    ];
}

function groqFillInTheBlankResponse(array $questions): array
{
    return [
        'choices' => [[
            'finish_reason' => 'stop',
            'message' => ['content' => json_encode(['questions' => $questions], JSON_THROW_ON_ERROR)],
        ]],
    ];
}

test('fill-in-the-blank normalizer drops answers that violate the answer contract', function () {
    $normalizer = app(QuizQuestionNormalizer::class);
    $questions = [
        fillInTheBlankQuestion('Which name is used? _____', str_repeat('x', 41)),
        fillInTheBlankQuestion('Complete the statement: _____', 'The array is empty'),
        fillInTheBlankQuestion('Which keyword starts ____ and ends _____?', 'const'),
        fillInTheBlankQuestion('Which keyword declares a constant? _____', 'constant'),
        fillInTheBlankQuestion('Which keyword declares a constant? _____', 'const.'),
        fillInTheBlankQuestion('Which keyword declares a constant? _____', 'const'),
    ];

    $normalized = $normalizer->normalize(
        json_encode(['questions' => $questions], JSON_THROW_ON_ERROR),
        'fill_in_the_blank',
        10,
        'groq',
    );

    expect($normalized)->toHaveCount(1)
        ->and($normalized[0]['correct_answer'])->toBe('const')
        ->and($normalized[0]['case_sensitive'])->toBeFalse();
});

test('fill-in-the-blank normalizer requires exactly one blank marker', function () {
    $normalizer = app(QuizQuestionNormalizer::class);

    expect(fn () => $normalizer->normalize(
        json_encode(['questions' => [
            fillInTheBlankQuestion('Which keyword declares a constant?', 'const'),
            fillInTheBlankQuestion('Which keyword declares _____ and _____?', 'const'),
        ]], JSON_THROW_ON_ERROR),
        'fill_in_the_blank',
        5,
        'groq',
    ))->toThrow(InvalidQuizOutputException::class, 'invalid');
});

test('fill-in-the-blank grading normalizes whitespace and punctuation and honors case sensitivity', function () {
    $caseInsensitive = new Question([
        'question_type' => 'fill_in_the_blank',
        'correct_answer' => 'array map',
        'accepted_answers' => ['array_map'],
        'case_sensitive' => false,
    ]);
    $caseSensitive = new Question([
        'question_type' => 'fill_in_the_blank',
        'correct_answer' => 'myValue',
        'accepted_answers' => ['my_value'],
        'case_sensitive' => true,
    ]);

    expect($caseInsensitive->isCorrectAnswer('  ARRAY   MAP. '))->toBeTrue()
        ->and($caseInsensitive->isCorrectAnswer('array_map!'))->toBeTrue()
        ->and($caseSensitive->isCorrectAnswer('myValue.'))->toBeTrue()
        ->and($caseSensitive->isCorrectAnswer('MYVALUE'))->toBeFalse()
        ->and($caseSensitive->isCorrectAnswer('my_value'))->toBeTrue();
});

test('topic fill-in-the-blank generation tops up only the missing valid questions', function () {
    Cache::flush();
    config([
        'ai.primary_provider' => 'groq',
        'ai.fallback_provider' => 'gemini',
        'services.groq.api_key' => 'test-key',
        'services.groq.model' => 'test-model',
        'services.groq.api_url' => 'https://api.groq.com/openai/v1/chat/completions',
        'services.gemini.api_key' => null,
    ]);

    $firstBatch = [
        fillInTheBlankQuestion('Which keyword declares constant 1? _____', 'const'),
        fillInTheBlankQuestion('Which keyword declares constant 2? _____', 'const'),
        fillInTheBlankQuestion('Which keyword declares constant 3? _____', 'const'),
    ];
    $topUpBatch = [
        fillInTheBlankQuestion('Which keyword declares constant 4? _____', 'const'),
        fillInTheBlankQuestion('Which keyword declares constant 5? _____', 'const'),
    ];
    Http::fake([
        'api.groq.com/openai/v1/chat/completions' => Http::sequence()
            ->push(groqFillInTheBlankResponse($firstBatch))
            ->push(groqFillInTheBlankResponse($topUpBatch)),
    ]);

    $questions = app(QuizGeneratorService::class)->generateStudentQuiz(
        'PHP',
        'constants',
        5,
        'intermediate',
        'fill_in_the_blank',
    );

    expect($questions)->toHaveCount(5);
    $requests = Http::recorded()->pluck(0);
    expect($requests)->toHaveCount(2)
        ->and($requests[1]['messages'][1]['content'])->toContain('previous_questions')
        ->and($requests[1]['messages'][1]['content'])->toContain('constant 1');
});
