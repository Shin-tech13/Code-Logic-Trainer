<?php

namespace App\Contracts;

interface QuizProvider
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * @param  array{prompt: string, format: string, count: int, exact_count?: bool}  $params
     * @return array<int, array{question_text: string, options: array<int,string>, question_type: string, correct_answer: string, accepted_answers: array<int,string>, case_sensitive: bool, explanation: string, needs_review: bool}>
     */
    public function generateQuiz(array $params): array;
}
