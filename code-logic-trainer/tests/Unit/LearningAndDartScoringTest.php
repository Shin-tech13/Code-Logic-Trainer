<?php

use App\Support\DartScoring;
use App\Support\KnowledgeLevel;
use Illuminate\Validation\ValidationException;

uses(Tests\TestCase::class);

test('knowledge levels keep the improvement tier distinct below fifty percent', function () {
    expect(KnowledgeLevel::forAccuracy(49.9))->toBe([
        'key' => 'needs_improvement',
        'label' => 'Needs More Improvement',
    ])->and(KnowledgeLevel::forAccuracy(50)['key'])->toBe('beginner')
        ->and(KnowledgeLevel::forAccuracy(70)['key'])->toBe('intermediate')
        ->and(KnowledgeLevel::forAccuracy(85)['key'])->toBe('advanced');
});

test('dart points are derived from bounded coordinates and selector positions', function () {
    expect(DartScoring::fromCoordinates(0.5, 0.5))->toBe(50)
        ->and(DartScoring::fromCoordinates(0.5, 0.34))->toBe(25)
        ->and(DartScoring::fromCoordinates(0.5, 0.2))->toBe(10)
        ->and(DartScoring::fromCoordinates(0.99, 0.99))->toBe(0)
        ->and(DartScoring::selectorPoints(0))->toBe(50)
        ->and(DartScoring::selectorPoints(1))->toBe(25)
        ->and(DartScoring::selectorPoints(2))->toBe(10)
        ->and(DartScoring::selectorPoints(3))->toBe(0);

    expect(fn () => DartScoring::fromCoordinates(1.1, 0.5))
        ->toThrow(ValidationException::class);
});
