<?php

namespace App\Services;

use App\Exceptions\InvalidQuizOutputException;
use App\Exceptions\QuizProviderConfigurationException;
use App\Exceptions\QuizProviderException;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class QuizGeneratorService
{
    public function __construct(
        private readonly QuizProviderResolver $providerResolver,
        private readonly TopicQuizPromptBuilder $topicPromptBuilder,
        private readonly DocumentQuizPromptBuilder $documentPromptBuilder,
        private readonly DocumentTextChunker $documentTextChunker,
    ) {}

    /**
     * @return array<int, array{question_text: string, options: array<int,string>, question_type: string, correct_answer: string, accepted_answers: array<int,string>, case_sensitive: bool, explanation: string, needs_review: bool}>
     */
    public function generateDocumentQuizFromText(
        string $sourceText,
        ?int $count = null,
        string $format = 'multiple_choice',
        ?string $requestId = null,
        bool $preferGemini = false,
        string $difficulty = 'intermediate',
    ): array {
        $this->ensureAiEnabled();

        $questionLimit = $count !== null && $count > 0 ? min($count, 150) : 150;
        try {
            $parsedExam = $format === 'multiple_choice' && $difficulty === 'intermediate'
                ? app(ExamQuestionParser::class)->parse($sourceText, $count, $format)
                : null;
        } catch (InvalidQuizOutputException $exception) {
            Log::channel('stderr')->warning('Local exam parsing rejected the document; using AI generation.', [
                'provider' => 'local_exam_parser',
                'failure_stage' => 'exam_parse_fallback',
                'exception_class' => $exception::class,
                'rejection_reason' => $exception->reasonCode,
                'extracted_text_empty' => trim($sourceText) === '',
                'extracted_text_character_count' => mb_strlen($sourceText),
                'request_id' => $requestId,
            ]);
            $parsedExam = null;
        }

        if ($parsedExam !== null) {
            return $parsedExam;
        }

        $maxChunkCharacters = (int) config('ai.document_chunk_characters', 24000);
        $chunks = $this->documentTextChunker->split($sourceText, $maxChunkCharacters);
        if ($chunks === []) {
            throw new RuntimeException('The document did not contain readable study material.');
        }

        $preferGemini = $preferGemini
            || mb_strlen($sourceText) > $maxChunkCharacters;
        $questions = [];
        $seenQuestions = [];
        $chunkCount = count($chunks);
        $lastGenerationFailure = null;

        foreach ($chunks as $index => $chunk) {
            $remaining = $questionLimit - count($questions);
            if ($remaining < 1) {
                break;
            }

            $chunksLeft = $chunkCount - $index;
            $chunkQuestionLimit = $count !== null && $count > 0
                ? (int) ceil($remaining / $chunksLeft)
                : min(50, (int) ceil($remaining / $chunksLeft));
            $chunkQuestionLimit = max(1, $chunkQuestionLimit);
            $prompt = $this->documentPromptBuilder->build($chunk, $chunkQuestionLimit, $format, $difficulty);
            $params = [
                'prompt' => $prompt,
                'format' => $format,
                'count' => $chunkQuestionLimit,
                'difficulty' => $difficulty,
                'exact_count' => false,
                'prefer_gemini' => $preferGemini,
                'cache_for_user' => false,
            ];
            $topUpPromptBuilder = $format === 'fill_in_the_blank'
                ? fn (int $missingCount, array $generatedQuestions): array => [
                    'prompt' => $this->documentPromptBuilder->build(
                        $chunk,
                        $missingCount,
                        $format,
                        $difficulty,
                        array_column($generatedQuestions, 'question_text'),
                    ),
                ]
                : null;

            try {
                $chunkQuestions = $this->providerResolver->generateQuiz($params, $topUpPromptBuilder);
            } catch (InvalidQuizOutputException|QuizProviderException|QuizProviderConfigurationException $exception) {
                if ($format !== 'fill_in_the_blank') {
                    throw $exception;
                }

                $lastGenerationFailure = $exception;
                Log::channel('stderr')->warning('A document chunk did not produce usable fill-in-the-blank questions; continuing with the remaining source.', [
                    'provider' => $exception->providerName,
                    'reason_code' => $exception instanceof InvalidQuizOutputException
                        ? $exception->reasonCode
                        : ($exception instanceof QuizProviderException ? $exception->providerErrorCode : $exception->reasonCode),
                    'chunk_index' => $index + 1,
                    'chunk_count' => $chunkCount,
                    'request_id' => $requestId,
                ]);

                continue;
            }

            foreach ($chunkQuestions as $question) {
                $identity = mb_strtolower(
                    preg_replace('/\s+/u', ' ', trim($question['question_text'])) ?? trim($question['question_text']),
                    'UTF-8',
                );
                if (isset($seenQuestions[$identity])) {
                    continue;
                }

                $questions[] = $question;
                $seenQuestions[$identity] = true;
                if (count($questions) >= $questionLimit) {
                    break;
                }
            }
        }

        if ($format === 'fill_in_the_blank' && $questions === []) {
            throw $lastGenerationFailure ?? new InvalidQuizOutputException('none', 'no_valid_questions');
        }

        return array_slice($questions, 0, $questionLimit);
    }

    /**
     * @return array<int, array{question_text: string, options: array<int,string>, question_type: string, correct_answer: string, accepted_answers: array<int,string>, case_sensitive: bool, explanation: string, needs_review: bool}>
     */
    public function generateStudentQuiz(
        string $language,
        string $topic,
        int $count = 10,
        string $difficulty = 'intermediate',
        string $format = 'multiple_choice',
    ): array {
        $count = max(5, min(20, $count));
        $params = [
            'prompt' => $this->topicPromptBuilder->build($language, $topic, $count, $difficulty, $format),
            'format' => $format,
            'count' => $count,
            'difficulty' => $difficulty,
            'exact_count' => $format === 'multiple_choice',
            'prefer_gemini' => false,
            'cache_for_user' => true,
        ];
        $topUpPromptBuilder = $format === 'fill_in_the_blank'
            ? fn (int $missingCount, array $generatedQuestions): array => [
                'prompt' => $this->topicPromptBuilder->build(
                    $language,
                    $topic,
                    $missingCount,
                    $difficulty,
                    $format,
                    array_column($generatedQuestions, 'question_text'),
                ),
            ]
            : null;

        return $this->providerResolver->generateQuiz($params, $topUpPromptBuilder);
    }

    private function ensureAiEnabled(): void
    {
        $this->providerResolver->assertFeatureEnabled();
    }
}
