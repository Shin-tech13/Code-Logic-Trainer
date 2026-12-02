<?php

namespace App\Services\QuizProviders;

use App\Contracts\QuizProvider;
use App\Services\GeminiQuizService;

class GeminiQuizProvider implements QuizProvider
{
    public function __construct(private readonly GeminiQuizService $gemini) {}

    public function name(): string
    {
        return 'gemini';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.gemini.api_key'))
            && filled(config('services.gemini.model'))
            && filled(config('services.gemini.api_url'));
    }

    public function generateQuiz(array $params): array
    {
        return $this->gemini->generateQuizFromPrompt(
            $params['prompt'],
            $params['format'],
            $params['count'],
            $params['exact_count'] ?? false,
        );
    }
}
