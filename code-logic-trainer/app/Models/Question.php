<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Question extends Model
{
    use HasFactory;

    protected $fillable = [
        'quiz_session_id',
        'quiz_id',
        'question_text',
        'options',
        'question_type',
        'correct_answer',
        'accepted_answers',
        'case_sensitive',
        'explanation',
        'needs_review',
    ];

    protected $casts = [
        'options' => 'array',
        'accepted_answers' => 'array',
        'case_sensitive' => 'boolean',
        'needs_review' => 'boolean',
    ];

    public function isCorrectAnswer(?string $answer): bool
    {
        if ($answer === null || trim($answer) === '') {
            return false;
        }

        if (($this->question_type ?? 'multiple_choice') !== 'fill_in_the_blank') {
            return trim((string) $this->correct_answer) === trim($answer);
        }

        $acceptedAnswers = array_merge(
            [(string) $this->correct_answer],
            $this->accepted_answers ?? [],
        );
        $caseSensitive = (bool) $this->case_sensitive;
        $normalizedAnswer = self::normalizeBlankAnswer($answer, $caseSensitive);

        foreach ($acceptedAnswers as $acceptedAnswer) {
            if (self::normalizeBlankAnswer((string) $acceptedAnswer, $caseSensitive) === $normalizedAnswer) {
                return true;
            }
        }

        return false;
    }

    private static function normalizeBlankAnswer(string $answer, bool $caseSensitive): string
    {
        $collapsedWhitespace = preg_replace('/\s+/u', ' ', trim($answer)) ?? trim($answer);
        $withoutTrailingPunctuation = preg_replace('/[.,!?;]+$/u', '', $collapsedWhitespace) ?? $collapsedWhitespace;
        $normalized = $withoutTrailingPunctuation === '' ? $collapsedWhitespace : $withoutTrailingPunctuation;

        return $caseSensitive ? $normalized : mb_strtolower($normalized, 'UTF-8');
    }

    public function quizSession()
    {
        return $this->belongsTo(QuizSession::class);
    }

    public function quiz()
    {
        return $this->belongsTo(Quiz::class);
    }
}
