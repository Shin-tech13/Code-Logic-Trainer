<?php

namespace App\Services;

use App\Exceptions\InvalidQuizOutputException;
use JsonException;

class QuizQuestionNormalizer
{
    /**
     * @return array<int, array{question_text: string, options: array<int,string>, question_type: string, correct_answer: string, accepted_answers: array<int,string>, case_sensitive: bool, explanation: string, needs_review: bool}>
     */
    public function normalize(
        string $raw,
        string $format,
        int $limit,
        string $provider,
        bool $requireExactCount = false,
    ): array {
        $raw = trim($raw);
        if (mb_strlen($raw) > 2_000_000) {
            throw new InvalidQuizOutputException($provider);
        }

        if (preg_match('/^```(?:json)?\s*(.*?)\s*```$/is', $raw, $matches) === 1) {
            $raw = trim($matches[1]);
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidQuizOutputException($provider);
        }

        if (is_array($decoded) && ! array_is_list($decoded) && is_array($decoded['questions'] ?? null)) {
            $decoded = $decoded['questions'];
        }
        if (! is_array($decoded) || ! array_is_list($decoded)
            || ($decoded === [] && $format !== 'fill_in_the_blank')) {
            throw new InvalidQuizOutputException($provider);
        }

        $valid = [];
        $seen = [];
        foreach ($decoded as $item) {
            $isFillInTheBlank = $format === 'fill_in_the_blank';
            $hasValidBase = is_array($item)
                && is_string($item['question_text'] ?? null)
                && trim($item['question_text']) !== ''
                && mb_strlen(trim($item['question_text'])) <= 3000
                && is_string($item['correct_answer'] ?? null)
                && trim($item['correct_answer']) !== ''
                && is_string($item['explanation'] ?? null)
                && trim($item['explanation']) !== ''
                && mb_strlen(trim($item['explanation'])) <= 1200
                && (! array_key_exists('needs_review', $item) || is_bool($item['needs_review']));
            if (! $hasValidBase) {
                if ($isFillInTheBlank) {
                    continue;
                }

                throw new InvalidQuizOutputException($provider);
            }

            $questionText = trim($item['question_text']);
            $normalizedQuestion = mb_strtolower(
                preg_replace('/\s+/u', ' ', $questionText) ?? $questionText,
                'UTF-8',
            );
            if (isset($seen[$normalizedQuestion])) {
                if ($isFillInTheBlank) {
                    continue;
                }

                throw new InvalidQuizOutputException($provider);
            }

            $options = $item['options'] ?? null;
            if (! is_array($options) || ! array_is_list($options)) {
                if ($isFillInTheBlank) {
                    continue;
                }

                throw new InvalidQuizOutputException($provider);
            }
            $rawVariants = $item['accepted_answers'] ?? [];
            if (! is_array($rawVariants) || ! array_is_list($rawVariants) || count($rawVariants) > 10) {
                if ($isFillInTheBlank) {
                    continue;
                }

                throw new InvalidQuizOutputException($provider);
            }
            $options = array_map(
                static fn ($option) => is_string($option) ? trim($option) : '',
                $options,
            );
            $correctAnswer = trim($item['correct_answer']);
            $acceptedAnswers = [];
            $caseSensitive = false;

            if ($format === 'multiple_choice') {
                if (! in_array(count($options), [3, 4], true)
                    || $rawVariants !== []
                    || in_array('', $options, true)
                    || count(array_filter($options, static fn ($option) => mb_strlen($option) > 500)) > 0
                    || count(array_unique(array_map(
                        static fn ($option) => mb_strtolower($option, 'UTF-8'),
                        $options,
                    ))) !== count($options)) {
                    throw new InvalidQuizOutputException($provider);
                }

                if (! in_array($correctAnswer, $options, true)
                    && preg_match('/^([A-D])(?:[.)])?$/i', $correctAnswer, $answerLabel) === 1) {
                    $answerIndex = ord(strtoupper($answerLabel[1])) - ord('A');
                    if (! isset($options[$answerIndex])) {
                        throw new InvalidQuizOutputException($provider);
                    }
                    $correctAnswer = $options[$answerIndex];
                }
                if (! in_array($correctAnswer, $options, true)) {
                    throw new InvalidQuizOutputException($provider);
                }
            } elseif ($format === 'fill_in_the_blank') {
                $caseSensitive = $item['case_sensitive'] ?? null;
                if ($options !== []
                    || ! is_bool($caseSensitive)
                    || ! $this->hasExactlyOneBlank($questionText)
                    || ! $this->isConciseAnswer($correctAnswer)
                    || $this->answerAppearsInQuestion($correctAnswer, $questionText)) {
                    continue;
                }

                foreach ($rawVariants as $variant) {
                    if (! is_string($variant) || ! $this->isConciseAnswer(trim($variant))
                        || $this->answerAppearsInQuestion(trim($variant), $questionText)) {
                        continue 2;
                    }
                    $acceptedAnswers[] = trim($variant);
                }
                $acceptedAnswers = array_values(array_unique(array_merge([$correctAnswer], $acceptedAnswers)));
            } else {
                throw new InvalidQuizOutputException($provider);
            }

            $valid[] = [
                'question_text' => $questionText,
                'options' => $options,
                'question_type' => $format,
                'correct_answer' => $correctAnswer,
                'accepted_answers' => $acceptedAnswers,
                'case_sensitive' => $caseSensitive,
                'explanation' => trim($item['explanation']),
                'needs_review' => $item['needs_review'] ?? true,
            ];
            $seen[$normalizedQuestion] = true;
        }

        if ($requireExactCount && count($valid) !== $limit) {
            throw new InvalidQuizOutputException($provider, 'wrong_question_count');
        }
        if ($format === 'fill_in_the_blank' && $decoded !== [] && $valid === []) {
            throw new InvalidQuizOutputException($provider, 'no_valid_questions');
        }

        return array_slice($valid, 0, $limit);
    }

    private function hasExactlyOneBlank(string $questionText): bool
    {
        preg_match_all('/_{3,}/u', $questionText, $matches);

        return count($matches[0]) === 1 && mb_strlen($matches[0][0]) === 5;
    }

    private function isConciseAnswer(string $answer): bool
    {
        $answer = trim($answer);
        if ($answer === '' || mb_strlen($answer) > 40
            || preg_match('/[\r\n]|\.\s*$/u', $answer) === 1
            || preg_match_all('/\S+/u', $answer) > 4
            || preg_match('/\b(?:is|are|was|were|returns?|contains?|means?|represents?|equals?|will|should|must|can)\b/iu', $answer) === 1
            || preg_match('/^(?:the|a|an|this|that|these|those)\b/iu', $answer) === 1) {
            return false;
        }

        return true;
    }

    private function answerAppearsInQuestion(string $answer, string $questionText): bool
    {
        $escapedAnswer = preg_quote($answer, '/');

        return preg_match(
            '/(?<![\p{L}\p{N}_])'.$escapedAnswer.'(?![\p{L}\p{N}_])/iu',
            $questionText,
        ) === 1;
    }
}
