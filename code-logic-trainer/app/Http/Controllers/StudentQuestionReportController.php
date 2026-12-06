<?php

namespace App\Http\Controllers;

use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\QuizSession;
use App\Models\SessionParticipant;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StudentQuestionReportController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'attempt_type' => ['required', Rule::in(['self_study', 'live'])],
            'attempt_id' => ['required', 'integer', 'min:1'],
            'question_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::in([
                'wrong_answer',
                'ambiguous',
                'typo_unclear_wording',
                'other',
            ])],
            'details' => ['nullable', 'string', 'max:500'],
        ]);

        [$question, $quizId, $answers] = $this->attemptQuestion($validated);
        $identity = [
            'reporter_user_id' => Auth::id(),
            'attempt_type' => $validated['attempt_type'],
            'attempt_id' => $validated['attempt_id'],
            'reported_question_id' => $question->id,
        ];

        if (QuestionReport::query()->where($identity)->exists()) {
            return $this->duplicateResponse();
        }

        $selectedAnswer = $answers[(string) $question->id] ?? $answers[$question->id] ?? null;
        $attributes = $identity + [
            'quiz_id' => $quizId,
            'question_id' => $question->id,
            'question_text_snapshot' => $question->question_text,
            'correct_answer_snapshot' => $question->correct_answer,
            'options_snapshot' => [
                'options' => $question->options ?? [],
                'accepted_answers' => $question->accepted_answers ?? [],
            ],
            'selected_answer_snapshot' => is_string($selectedAnswer) ? $selectedAnswer : null,
            'reason' => $validated['reason'],
            'details' => $validated['details'] ?? null,
            'status' => 'open',
        ];

        try {
            QuestionReport::query()->create($attributes);
        } catch (QueryException $exception) {
            if (! QuestionReport::query()->where($identity)->exists()) {
                throw $exception;
            }

            return $this->duplicateResponse();
        }

        return back()->with('question_report_status', 'Thanks for reporting this question. An instructor can review it.');
    }

    /**
     * @return array{0: Question, 1: int|null, 2: array}
     */
    private function attemptQuestion(array $validated): array
    {
        if ($validated['attempt_type'] === 'self_study') {
            $attempt = QuizSession::query()
                ->whereKey($validated['attempt_id'])
                ->where('student_id', Auth::id())
                ->where('type', 'self_study')
                ->where('status', 'completed')
                ->firstOrFail();
            $question = $attempt->questions()->whereKey($validated['question_id'])->firstOrFail();

            return [$question, null, $attempt->answers ?? []];
        }

        $participant = SessionParticipant::query()
            ->whereKey($validated['attempt_id'])
            ->where('student_id', Auth::id())
            ->where('status', 'completed')
            ->with('quizSession')
            ->firstOrFail();
        $session = $participant->quizSession;
        abort_unless($session && $session->type === 'live' && $session->quiz_id, 404);

        $question = Question::query()
            ->where('quiz_id', $session->quiz_id)
            ->whereKey($validated['question_id'])
            ->firstOrFail();

        return [$question, $session->quiz_id, $participant->answers ?? []];
    }

    private function duplicateResponse()
    {
        return back()->with(
            'question_report_status',
            'You have already reported this question for this attempt. Thanks for helping improve the quiz.'
        );
    }
}
