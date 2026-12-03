<?php

namespace App\Services;

class DocumentQuizGenerationService
{
    public function __construct(private readonly QuizGeneratorService $generator) {}

    /**
     * @return array<int, array{question_text: string, options: array<int,string>, question_type: string, correct_answer: string, accepted_answers: array<int,string>, case_sensitive: bool, explanation: string, needs_review: bool}>
     */
    public function generate(
        string $sourceText,
        ?int $count,
        string $format,
        string $requestId,
    ): array {
        return $this->generator->generateDocumentQuizFromText(
            $sourceText,
            $count,
            $format,
            $requestId,
            true,
        );
    }
}
