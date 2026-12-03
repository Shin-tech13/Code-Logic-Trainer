<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidQuizOutputException;
use App\Exceptions\QuizGenerationCancelledException;
use App\Exceptions\QuizProviderConfigurationException;
use App\Exceptions\QuizProviderException;
use App\Models\QuizSession;
use App\Models\SessionParticipant;
use App\Models\UploadedFile as StoredUpload;
use App\Services\AnalyticsService;
use App\Services\GeminiQuizService;
use App\Services\QuizGeneratorService;
use App\Services\QuizRewardService;
use App\Support\DartScoring;
use App\Support\QuestionTimer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class StudentQuizController extends Controller
{
    public const TIMEOUT_ANSWER = '__time_expired__';

    protected QuizGeneratorService $aiService;

    protected GeminiQuizService $documentQuizService;

    public function __construct(QuizGeneratorService $aiService, GeminiQuizService $documentQuizService)
    {
        $this->aiService = $aiService;
        $this->documentQuizService = $documentQuizService;
    }

    // Resume the student's latest quiz when one exists.
    public function index(AnalyticsService $analytics)
    {
        $student = Auth::user();
        $session = QuizSession::where('student_id', $student->id)
            ->latest()
            ->first();
        $activeSession = QuizSession::query()
            ->where('student_id', $student->id)
            ->where('type', 'self_study')
            ->where('status', 'active')
            ->latest('updated_at')
            ->first();
        $progressWidget = $analytics->studentWidget($student);

        $liveSessions = QuizSession::live()
            ->whereIn('status', ['waiting', 'in_progress'])
            ->where(function ($eligibility) use ($student) {
                $email = strtolower(trim((string) $student->personal_email));

                $eligibility->where(function ($specificRoster) use ($student, $email) {
                    $specificRoster->whereNotNull('roster_mode')
                        ->whereHas('invitees', function ($invitees) use ($student, $email) {
                            $invitees->where('user_id', $student->id);
                            if ($email !== '') {
                                $invitees->orWhereRaw('LOWER(email) = ?', [$email]);
                            }
                        });
                });

                if ($student->is_whitelisted) {
                    $eligibility->orWhereNull('roster_mode');
                }
            })
            ->whereDoesntHave('participants', fn ($participants) => $participants
                ->where('student_id', $student->id)
                ->where('status', 'completed'))
            ->with([
                'quiz:id,title',
                'participants' => fn ($participants) => $participants
                    ->where('student_id', $student->id)
                    ->select('id', 'quiz_session_id', 'student_id', 'status'),
            ])
            ->orderByRaw("CASE WHEN status = 'in_progress' THEN 0 ELSE 1 END")
            ->latest('created_at')
            ->limit(4)
            ->get();

        return view('student.dashboard', [
            'session' => $session,
            'activeSession' => $activeSession,
            'progressWidget' => $progressWidget,
            'liveSessions' => $liveSessions,
            'programmingLanguageOptions' => config('languages.options'),
            'documentGenerationId' => (string) Str::uuid(),
        ]);
    }

    public function history(Request $request)
    {
        $studentId = Auth::id();
        $filters = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'type' => ['nullable', Rule::in(['self_study', 'live'])],
            'difficulty' => ['nullable', Rule::in(array_keys(config('ai.quiz_difficulties', [])))],
            'attempt_id' => ['nullable', 'integer'],
        ]);

        $selfStudyAttempts = DB::table('quiz_sessions')
            ->selectRaw("'self_study' as history_type")
            ->addSelect('id as attempt_id', 'updated_at as taken_at', 'score', 'node_earned')
            ->selectRaw('(SELECT COUNT(*) FROM questions WHERE questions.quiz_session_id = quiz_sessions.id) as total')
            ->addSelect('language', 'topic', 'difficulty')
            ->selectRaw('NULL as quiz_title')
            ->where('student_id', $studentId)
            ->where('type', 'self_study')
            ->where('status', 'completed');

        $liveAttempts = DB::table('session_participants as participants')
            ->join('quiz_sessions as sessions', 'sessions.id', '=', 'participants.quiz_session_id')
            ->join('quizzes', 'quizzes.id', '=', 'sessions.quiz_id')
            ->selectRaw("'live' as history_type")
            ->addSelect(
                'participants.id as attempt_id',
                'participants.updated_at as taken_at',
                'participants.score',
                'participants.node_earned',
            )
            ->selectRaw('(SELECT COUNT(*) FROM questions WHERE questions.quiz_id = quizzes.id) as total')
            ->selectRaw('NULL as language, NULL as topic, NULL as difficulty, quizzes.title as quiz_title')
            ->where('participants.student_id', $studentId)
            ->where('participants.status', 'completed')
            ->where('sessions.type', 'live');

        $allAttempts = $selfStudyAttempts->unionAll($liveAttempts);
        $makeAttemptsQuery = fn () => DB::query()
            ->fromSub(clone $allAttempts, 'history_attempts');
        $applyFilters = static function ($query) use ($filters): void {
            if (! empty($filters['type'])) {
                $query->where('history_type', $filters['type']);
            }
            if (! empty($filters['difficulty'])) {
                $query->where('history_type', 'self_study')
                    ->where('difficulty', $filters['difficulty']);
            }
            if (! empty($filters['attempt_id'])) {
                $query->where('attempt_id', $filters['attempt_id']);
            }
            if (! empty($filters['date_from'])) {
                $query->whereDate('taken_at', '>=', $filters['date_from']);
            }
            if (! empty($filters['date_to'])) {
                $query->whereDate('taken_at', '<=', $filters['date_to']);
            }
        };
        $summaryColumns = 'COUNT(*) as attempts, '
            .'MAX(CASE WHEN total > 0 THEN score * 100.0 / total END) as best_score, '
            .'AVG(CASE WHEN total > 0 THEN score * 100.0 / total END) as average_score, '
            .'SUM(COALESCE(node_earned, 0)) as total_node, '
            .'COUNT(node_earned) as reward_records';

        $overallSummary = $makeAttemptsQuery()
            ->selectRaw($summaryColumns)
            ->first();
        $hasHistoryFilters = ! empty($filters['date_from'])
            || ! empty($filters['date_to'])
            || ! empty($filters['type'])
            || ! empty($filters['difficulty'])
            || ! empty($filters['attempt_id']);
        $summary = $overallSummary;
        if ($hasHistoryFilters) {
            $summaryQuery = $makeAttemptsQuery();
            $applyFilters($summaryQuery);
            $summary = $summaryQuery->selectRaw($summaryColumns)->first();
        }

        $firstAttempt = $makeAttemptsQuery()
            ->orderBy('taken_at')
            ->orderBy('attempt_id')
            ->first(['history_type', 'attempt_id']);
        $studentBadges = Auth::user()->badges ?? [];

        $weeklyDelta = null;
        if (empty($filters['date_from']) && empty($filters['date_to']) && empty($filters['attempt_id'])) {
            $recentStart = now()->subDays(7);
            $previousStart = now()->subDays(14);
            $weeklyQuery = $makeAttemptsQuery()->where('taken_at', '>=', $previousStart);
            if (! empty($filters['type'])) {
                $weeklyQuery->where('history_type', $filters['type']);
            }
            if (! empty($filters['difficulty'])) {
                $weeklyQuery->where('history_type', 'self_study')
                    ->where('difficulty', $filters['difficulty']);
            }
            $weekly = $weeklyQuery
                ->selectRaw(
                    'COUNT(CASE WHEN taken_at >= ? THEN 1 END) as recent_count, '
                    .'AVG(CASE WHEN taken_at >= ? AND total > 0 THEN score * 100.0 / total END) as recent_average, '
                    .'COUNT(CASE WHEN taken_at < ? THEN 1 END) as previous_count, '
                    .'AVG(CASE WHEN taken_at < ? AND total > 0 THEN score * 100.0 / total END) as previous_average',
                    [$recentStart, $recentStart, $recentStart, $recentStart],
                )
                ->first();

            if ($weekly->recent_count > 0 && $weekly->previous_count > 0
                && $weekly->recent_average !== null && $weekly->previous_average !== null) {
                $weeklyDelta = round((float) $weekly->recent_average - (float) $weekly->previous_average, 1);
            }
        }

        $attemptsQuery = $makeAttemptsQuery();
        $applyFilters($attemptsQuery);
        $history = $attemptsQuery
            ->select('history_attempts.*')
            ->orderByDesc('taken_at')
            ->orderByDesc('attempt_id')
            ->paginate(10)
            ->withQueryString();

        $selfStudyIds = $history->getCollection()
            ->where('history_type', 'self_study')
            ->pluck('attempt_id');
        $liveParticipantIds = $history->getCollection()
            ->where('history_type', 'live')
            ->pluck('attempt_id');

        $selfStudySessions = QuizSession::query()
            ->with('questions')
            ->whereIn('id', $selfStudyIds)
            ->get()
            ->keyBy('id');
        $liveParticipants = SessionParticipant::query()
            ->with('quizSession.quiz.questions')
            ->whereIn('id', $liveParticipantIds)
            ->get()
            ->keyBy('id');

        $history->getCollection()->transform(function ($attempt) use ($selfStudySessions, $liveParticipants) {
            if ($attempt->history_type === 'self_study') {
                $session = $selfStudySessions->get($attempt->attempt_id);

                return $this->historyEntry(
                    title: trim(($session->language ?? '').': '.($session->topic ?? ''), ': '),
                    takenAt: $session->updated_at,
                    score: $session->score,
                    questions: $session->questions,
                    answers: $session->answers ?? [],
                    type: 'self_study',
                    attemptId: $attempt->attempt_id,
                    nodeEarned: $attempt->node_earned === null ? null : (int) $attempt->node_earned,
                    language: $session->language,
                    topic: $session->topic,
                    difficulty: $session->difficulty,
                );
            }

            $participant = $liveParticipants->get($attempt->attempt_id);
            $session = $participant->quizSession;

            return $this->historyEntry(
                title: $session->quiz->title,
                takenAt: $participant->updated_at,
                score: $participant->score,
                questions: $session->quiz->questions,
                answers: $participant->answers ?? [],
                type: 'live',
                attemptId: $attempt->attempt_id,
                nodeEarned: $attempt->node_earned === null ? null : (int) $attempt->node_earned,
                language: null,
                topic: null,
                difficulty: null,
            );
        });

        $history->getCollection()->transform(function (array $attempt) use ($overallSummary, $firstAttempt, $studentBadges) {
            $attempt['is_personal_best'] = $attempt['accuracy'] !== null
                && $overallSummary->best_score !== null
                && abs($attempt['accuracy'] - (float) $overallSummary->best_score) < 0.05;
            $attempt['badge_earned'] = in_array('First quiz', $studentBadges, true)
                && $firstAttempt?->history_type === $attempt['type']
                && (string) $firstAttempt->attempt_id === (string) $attempt['attempt_id']
                ? 'First quiz'
                : null;
            $attempt['previous_topic_score'] = null;

            return $attempt;
        });

        $topicAttempts = $history->getCollection()
            ->filter(fn (array $attempt) => $attempt['type'] === 'self_study' && $attempt['language'] && $attempt['topic'])
            ->groupBy(fn (array $attempt) => $attempt['language'].'|'.$attempt['topic']);
        $previousTopicScores = [];
        foreach ($topicAttempts as $attempts) {
            $chronological = $attempts
                ->sortBy(fn (array $attempt) => $attempt['taken_at']?->getTimestamp() ?? 0)
                ->values();

            for ($index = 1; $index < $chronological->count(); $index++) {
                $attempt = $chronological[$index];
                $previousTopicScores[$attempt['type'].':'.$attempt['attempt_id']] = $chronological[$index - 1]['accuracy'];
            }
        }
        $history->setCollection($history->getCollection()->map(function (array $attempt) use ($previousTopicScores) {
            $attempt['previous_topic_score'] = $previousTopicScores[$attempt['type'].':'.$attempt['attempt_id']] ?? null;

            return $attempt;
        }));

        return view('student.history', compact('history', 'filters', 'summary', 'overallSummary', 'weeklyDelta'));
    }

    private function historyEntry(
        string $title,
        $takenAt,
        int $score,
        $questions,
        array $answers,
        string $type,
        int $attemptId,
        ?int $nodeEarned,
        ?string $language,
        ?string $topic,
        ?string $difficulty = null,
    ): array {
        $reviewAnswers = $questions->values()->map(function ($question, $index) use ($answers) {
            $answer = $answers[$question->id] ?? null;
            $isCorrect = $question->isCorrectAnswer($answer);

            return [
                'number' => $index + 1,
                'question' => $question->question_text,
                'answer' => $answer === self::TIMEOUT_ANSWER
                    ? 'Time expired'
                    : (trim((string) $answer) !== '' ? $answer : 'No answer submitted'),
                'correct_answer' => $question->correct_answer,
                'explanation' => filled($question->explanation)
                    ? $question->explanation
                    : 'No explanation provided.',
                'is_correct' => $isCorrect,
            ];
        })->values();
        $total = $questions->count();
        $correctCount = $reviewAnswers->where('is_correct', true)->count();

        return [
            'title' => $title !== '' ? $title : 'Quiz',
            'taken_at' => $takenAt,
            'score' => $score,
            'total' => $total,
            'accuracy' => $total > 0 ? round(($correctCount / $total) * 100, 1) : null,
            'correct_count' => $correctCount,
            'incorrect' => $reviewAnswers->where('is_correct', false)->values(),
            'answers' => $reviewAnswers,
            'type' => $type,
            'attempt_id' => $attemptId,
            'node_earned' => $nodeEarned,
            'language' => $language,
            'topic' => $topic,
            'difficulty' => $difficulty,
        ];
    }

    // Keep generated source PDFs associated with the student who uploaded them.
    public function generateFromDocument(Request $request)
    {
        set_time_limit(300);
        ignore_user_abort(true);
        $upload = null;
        $requestId = (string) Str::uuid();
        $failureStage = 'validation';
        $extractedText = null;
        $generationId = null;

        try {
            $request->merge([
                'seconds_per_question' => QuestionTimer::normalize($request->input('seconds_per_question')),
                'timer_enabled' => $request->boolean('timer_enabled', false),
                'dart_mode' => $request->input('dart_mode'),
                'generation_id' => $request->input('generation_id', (string) Str::uuid()),
                'difficulty' => $request->input('difficulty', 'intermediate'),
            ]);

            $validated = $request->validate([
                'pdf' => ['required', 'file', 'mimes:pdf', 'max:20480'],
                'title' => ['required', 'string', 'max:255'],
                'language' => ['required', 'string', Rule::in(array_column(config('languages.options'), 'value'))],
                'count' => ['nullable', 'integer', 'min:0', 'max:150'],
                'quiz_format' => ['required', 'in:multiple_choice,fill_in_the_blank'],
                'difficulty' => ['required', Rule::in(array_keys(config('ai.quiz_difficulties', [])))],
                'seconds_per_question' => ['required', 'integer', 'between:1,100'],
                'timer_enabled' => ['required', 'boolean'],
                'dart_mode' => ['nullable', Rule::in(['bonus_throw', 'answer_selector', 'multiplier_round'])],
                'generation_id' => ['required', 'uuid'],
            ]);
            if (($validated['dart_mode'] ?? null) === 'answer_selector'
                && $validated['quiz_format'] !== 'multiple_choice') {
                throw ValidationException::withMessages([
                    'dart_mode' => 'Answer selector mode requires multiple-choice questions.',
                ]);
            }
            $generationId = $validated['generation_id'];
            $cancelKey = 'student-document-generation:'.Auth::id().':'.$generationId.':cancel';
            Cache::forget($cancelKey);

            $failureStage = 'file_storage';
            $this->ensureDocumentGenerationActive($cancelKey);
            $file = $request->file('pdf');
            $header = file_get_contents($file->getRealPath(), false, null, 0, 5);
            if ($file->getMimeType() !== 'application/pdf' || $header !== '%PDF-') {
                throw ValidationException::withMessages([
                    'pdf' => 'The uploaded file must contain a valid PDF document.',
                ]);
            }

            $path = $file->store('uploads/pdf', 'local');
            if (! is_string($path) || $path === '') {
                throw new RuntimeException('The PDF could not be stored.');
            }

            $upload = StoredUpload::create([
                'student_id' => Auth::id(),
                'file_path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'file_size' => $file->getSize(),
                'page_count' => $this->countPdfPages(file_get_contents($file->getRealPath()) ?: ''),
                'status' => 'pending',
            ]);

            $failureStage = 'pdf_extraction';
            $this->ensureDocumentGenerationActive($cancelKey);
            $extractedText = $this->documentQuizService->extractPdfText(Storage::disk('local')->path($path));
            if (trim($extractedText) === '') {
                throw new RuntimeException('The PDF did not contain extractable text.');
            }
            $this->ensureDocumentGenerationActive($cancelKey);

            $failureStage = 'quiz_generation';
            $questionsData = $this->aiService->generateDocumentQuizFromText(
                $extractedText,
                isset($validated['count']) && (int) $validated['count'] > 0
                    ? (int) $validated['count']
                    : null,
                $validated['quiz_format'],
                $requestId,
                false,
                $validated['difficulty'],
            );
            $this->ensureDocumentGenerationActive($cancelKey);

            $failureStage = 'persistence';
            $session = DB::transaction(function () use ($validated, $questionsData, $upload) {
                $session = QuizSession::create([
                    'student_id' => Auth::id(),
                    'language' => $validated['language'],
                    'topic' => $validated['title'],
                    'seconds_per_question' => $validated['seconds_per_question'],
                    'timer_enabled' => $validated['timer_enabled'],
                    'dart_mode' => $validated['dart_mode'] ?? null,
                    'source_file_id' => $upload->id,
                    'quiz_format' => $validated['quiz_format'],
                    'difficulty' => $validated['difficulty'],
                ]);

                foreach ($questionsData as $question) {
                    $session->questions()->create([
                        'question_text' => $question['question_text'],
                        'options' => $question['options'],
                        'question_type' => $question['question_type'],
                        'correct_answer' => $question['correct_answer'],
                        'accepted_answers' => $question['accepted_answers'],
                        'case_sensitive' => $question['case_sensitive'] ?? false,
                        'explanation' => $question['explanation'],
                        'needs_review' => $question['needs_review'],
                    ]);
                }

                $upload->update(['status' => 'processed']);

                return $session;
            });

            return response()->json([
                'success' => true,
                'question_count' => count($questionsData),
                'seconds_per_question' => $session->seconds_per_question,
                'redirect_url' => route('student.play', $session),
                'session_id' => $session->id,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the highlighted upload details.',
                'errors' => $e->errors(),
            ], 422);
        } catch (QuizGenerationCancelledException) {
            if ($upload) {
                Storage::disk('local')->delete($upload->file_path);
                $upload->delete();
            }

            return response()->json([
                'success' => false,
                'cancelled' => true,
                'message' => 'PDF quiz generation was stopped.',
            ], 409);
        } catch (Throwable $e) {
            $provider = match (true) {
                $e instanceof QuizProviderException,
                $e instanceof QuizProviderConfigurationException,
                $e instanceof InvalidQuizOutputException => $e->providerName,
                $failureStage === 'pdf_extraction' => 'gemini',
                $failureStage === 'quiz_generation' => 'groq',
                default => null,
            };
            $failureStage = $e instanceof InvalidQuizOutputException
                ? 'ai_output_parsing'
                : $failureStage;

            Log::channel('stderr')->error('Student PDF quiz generation failed.', [
                'provider' => $provider,
                'failure_stage' => $failureStage,
                'exception_class' => $e::class,
                'underlying_exception_class' => $e->getPrevious() ? $e->getPrevious()::class : null,
                'configuration_reason' => $e instanceof QuizProviderConfigurationException
                    ? $e->reasonCode
                    : null,
                'setting_name' => $e instanceof QuizProviderConfigurationException
                    ? $e->settingName
                    : null,
                'http_status' => $e instanceof QuizProviderException ? $e->httpStatus : null,
                'provider_error_code' => $e instanceof QuizProviderException ? $e->providerErrorCode : null,
                'rejection_reason' => $e instanceof InvalidQuizOutputException ? $e->reasonCode : null,
                'extracted_text_empty' => $extractedText === null || trim($extractedText) === '',
                'extracted_text_character_count' => $extractedText === null ? 0 : mb_strlen($extractedText),
                'request_id' => $requestId,
            ]);

            if ($upload) {
                $upload->update(['status' => 'failed']);
            }

            $message = match (true) {
                $e instanceof QuizProviderConfigurationException => 'Quiz generation is currently unavailable. Please try again later or contact your instructor.',
                $e instanceof QuizProviderException => $e->transient
                    ? 'Quiz generation is temporarily unavailable. Please try again later.'
                    : 'Quiz generation is currently unavailable. Please try again later or contact your instructor.',
                $e instanceof InvalidQuizOutputException => 'The generated quiz could not be validated. Try a clearer PDF or fewer questions.',
                $failureStage === 'pdf_extraction' => $extractedText === null || trim($extractedText) === ''
                    ? 'This PDF contains little or no readable text. It may be scanned or image-only. Try a searchable PDF or use the topic quiz instead.'
                    : 'The PDF could not be read. It may be corrupted or password-protected. Try another PDF.',
                default => 'Quiz generation could not be completed. Check the PDF and try again later.',
            };
            $status = $e instanceof QuizProviderConfigurationException || $e instanceof QuizProviderException
                ? 503
                : 502;

            return response()->json([
                'success' => false,
                'message' => $message,
            ], $status);
        } finally {
            if ($generationId !== null) {
                Cache::forget('student-document-generation:'.Auth::id().':'.$generationId.':cancel');
            }
        }
    }

    public function cancelDocumentGeneration(Request $request)
    {
        $validated = $request->validate(['generation_id' => ['required', 'uuid']]);
        Cache::put(
            'student-document-generation:'.Auth::id().':'.$validated['generation_id'].':cancel',
            true,
            now()->addMinutes(10),
        );

        return response()->json(['cancelled' => true]);
    }

    private function ensureDocumentGenerationActive(string $cancelKey): void
    {
        if (connection_aborted() || Cache::get($cancelKey, false)) {
            throw new QuizGenerationCancelledException;
        }
    }

    private function countPdfPages(string $contents): ?int
    {
        if ($contents === '' || ! str_starts_with($contents, '%PDF-')) {
            return null;
        }

        $count = preg_match_all('/\/Type\s*\/Page\b/', $contents);

        return $count > 0 ? $count : null;
    }

    // The student dashboard calls this endpoint with fetch and expects JSON.
    public function generate(Request $request)
    {
        // AI generation can take up to three minutes.
        set_time_limit(180);
        $requestId = (string) Str::uuid();

        try {
            $request->merge([
                'seconds_per_question' => QuestionTimer::normalize($request->input('seconds_per_question')),
                'timer_enabled' => $request->boolean('timer_enabled', false),
                'difficulty' => $request->input('difficulty', 'intermediate'),
                'quiz_format' => $request->input('quiz_format', 'multiple_choice'),
            ]);

            $validated = $request->validate([
                'language' => ['required', 'string', Rule::in(array_column(config('languages.options'), 'value'))],
                'topic' => ['required', 'string', 'max:255'],
                'seconds_per_question' => ['required', 'integer', 'between:1,100'],
                'timer_enabled' => ['required', 'boolean'],
                'dart_mode' => ['nullable', Rule::in(['bonus_throw', 'answer_selector', 'multiplier_round'])],
                'difficulty' => ['required', Rule::in(array_keys(config('ai.quiz_difficulties', [])))],
                'quiz_format' => ['required', Rule::in(['multiple_choice', 'fill_in_the_blank'])],
            ]);
            if (($validated['dart_mode'] ?? null) === 'answer_selector'
                && $validated['quiz_format'] !== 'multiple_choice') {
                throw ValidationException::withMessages([
                    'dart_mode' => 'Answer selector mode requires multiple-choice questions.',
                ]);
            }
            $questionsData = $this->aiService->generateStudentQuiz(
                $validated['language'],
                $validated['topic'],
                10,
                $validated['difficulty'],
                $validated['quiz_format'],
            );

            if (empty($questionsData) || ! is_array($questionsData)) {
                return response()->json([
                    'success' => false,
                    'message' => 'The AI returned an empty quiz. Please try a different topic.',
                ], 422);
            }

            // Keep the session and its questions together if persistence fails.
            $session = DB::transaction(function () use ($validated, $questionsData) {
                $session = QuizSession::create([
                    'student_id' => Auth::id(),
                    'language' => $validated['language'],
                    'topic' => $validated['topic'],
                    'seconds_per_question' => $validated['seconds_per_question'],
                    'timer_enabled' => $validated['timer_enabled'],
                    'dart_mode' => $validated['dart_mode'] ?? null,
                    'difficulty' => $validated['difficulty'],
                    'quiz_format' => $validated['quiz_format'],
                ]);

                foreach ($questionsData as $q) {
                    if (! is_array($q)) {
                        // Ignore malformed provider entries.
                        continue;
                    }

                    $session->questions()->create([
                        'question_text' => $q['question_text'] ?? '',
                        'options' => $q['options'] ?? [],
                        'question_type' => $q['question_type'] ?? $validated['quiz_format'],
                        'correct_answer' => $q['correct_answer'] ?? '',
                        'accepted_answers' => $q['accepted_answers'] ?? [],
                        'case_sensitive' => $q['case_sensitive'] ?? false,
                        'explanation' => $q['explanation'] ?? '',
                    ]);
                }

                return $session;
            });

            return response()->json([
                'success' => true,
                'redirect_url' => route('student.play', $session->id),
                'session_id' => $session->id,
                'seconds_per_question' => $session->seconds_per_question,
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $e->errors(),
            ], 422);
        } catch (QuizProviderConfigurationException $e) {
            Log::channel('stderr')->warning('Student quiz generation provider is not configured.', [
                'provider' => $e->providerName,
                'reason_code' => $e->reasonCode,
                'setting_name' => $e->settingName,
                'request_id' => $requestId,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Quiz generation is currently unavailable. Please try again later or contact your instructor.',
            ], 503);
        } catch (QuizProviderException $e) {
            Log::channel('stderr')->warning('Student quiz generation provider request failed.', [
                'provider' => $e->providerName,
                'http_status' => $e->httpStatus,
                'provider_error_code' => $e->providerErrorCode,
                'transient' => $e->transient,
                'request_id' => $requestId,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Quiz generation is temporarily unavailable. Please try again later.',
            ], 503);
        } catch (InvalidQuizOutputException $e) {
            Log::channel('stderr')->warning('Student quiz generation output could not be validated.', [
                'provider' => $e->providerName,
                'reason_code' => $e->reasonCode,
                'request_id' => $requestId,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Quiz generation could not be validated. Please try again later.',
            ], 503);
        } catch (Throwable $e) {
            Log::channel('stderr')->error('Student quiz generation failed.', [
                'exception_class' => $e::class,
                'request_id' => $requestId,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Quiz generation could not be completed. Please try again later.',
            ], 502);
        }
    }

    public function play(QuizSession $session)
    {
        abort_unless($session->student_id === Auth::id(), 403);

        $session->load('questions');
        $secondsPerQuestion = QuestionTimer::normalize($session->seconds_per_question);
        foreach ($session->questions as $question) {
            app(AnalyticsService::class)->record([
                'user_id' => Auth::id(),
                'role' => Auth::user()->role,
                'session_id' => $session->id,
                'question_id' => $question->id,
                'topic' => $session->topic,
                'language' => $session->language,
                'event_type' => 'question_shown',
            ]);
        }

        $timerEnabled = $session->timer_enabled;

        return view('student.play', compact('session', 'secondsPerQuestion', 'timerEnabled'));
    }

    // Keep answer review locked until submission is complete.
    public function results(QuizSession $session)
    {
        abort_unless($session->student_id === Auth::id(), 403);
        abort_unless($session->status === 'completed', 409, 'Submit this quiz before viewing its results.');

        $session->load('questions');
        $rewards = [
            'node_awarded' => $session->node_earned,
            'node_bonus' => $session->node_bonus,
            'total_node' => Auth::user()->node_balance,
            'streak' => Auth::user()->quiz_streak,
            'badges' => Auth::user()->badges ?? [],
        ];

        return view('student.results', compact('session', 'rewards'));
    }

    // Check answers server-side; keep the answer key out of the quiz page.
    public function answer(Request $request, QuizSession $session)
    {
        abort_unless($session->student_id === Auth::id(), 403);
        abort_unless($session->status === 'active', 409, 'This quiz has already been submitted.');
        abort_unless(! $session->bonus_pending, 409, 'Complete the bonus round before changing answers.');

        $validated = $request->validate([
            'question_id' => ['required', 'integer'],
            'answer' => ['nullable', 'string', 'max:1000'],
            'timed_out' => ['required', 'boolean'],
        ]);

        $question = $session->questions()->findOrFail($validated['question_id']);
        $timedOut = $validated['timed_out'];
        $answer = $validated['answer'];
        $normalizedAnswer = trim((string) $answer);
        $normalizedOptions = array_map(
            static fn ($option) => trim((string) $option),
            $question->options ?? []
        );

        if ($timedOut) {
            abort_if($answer !== null && $normalizedAnswer !== '', 422, 'Timed-out answers cannot include a selected option.');
        } elseif ($question->question_type === 'fill_in_the_blank') {
            // The model checks free-text variants against accepted answers.
        } elseif (! in_array($normalizedAnswer, $normalizedOptions, true)) {
            abort(422, 'A submitted answer is not one of the available options.');
        }

        $isCorrect = ! $timedOut && $question->isCorrectAnswer($normalizedAnswer);
        $nodeForAnswer = 0;
        $sessionNodeBonus = (int) $session->node_bonus;

        if ($session->dart_mode === 'answer_selector') {
            $optionIndex = array_search($normalizedAnswer, $normalizedOptions, true);
            if ($isCorrect && $optionIndex !== false) {
                $nodeForAnswer = DartScoring::selectorPoints($optionIndex);
            }

            $nodeBreakdown = $session->node_breakdown ?? [];
            $nodeBreakdown[(string) $question->id] = $nodeForAnswer;
            $sessionNodeBonus = array_sum(array_map('intval', $nodeBreakdown));
            $session->update([
                'node_breakdown' => $nodeBreakdown,
                'node_bonus' => $sessionNodeBonus,
            ]);
        }

        $response = [
            'success' => true,
            'is_correct' => $isCorrect,
            'correct_answer_points' => (int) $isCorrect,
            'node_bonus' => $nodeForAnswer,
            'session_node_bonus' => $sessionNodeBonus,
        ];

        $selectionKey = 'analytics.quiz.'.$session->id.'.question.'.$question->id;
        $previousSelection = session($selectionKey);
        if ($previousSelection !== null && $previousSelection !== $normalizedAnswer) {
            app(AnalyticsService::class)->record([
                'user_id' => Auth::id(),
                'role' => Auth::user()->role,
                'session_id' => $session->id,
                'question_id' => $question->id,
                'topic' => $session->topic,
                'language' => $session->language,
                'event_type' => 'answer_changed',
                'payload' => [
                    'selected_option' => $question->question_type === 'fill_in_the_blank' ? null : $normalizedAnswer,
                ],
            ]);
        }
        session([$selectionKey => $normalizedAnswer]);

        if (! $isCorrect) {
            $response['correct_answer'] = $question->correct_answer;
            $response['explanation'] = $question->explanation;
        } else {
            $response['dart_mode'] = $session->dart_mode;
        }

        return response()->json($response);
    }

    public function recordDartThrow(Request $request, QuizSession $session)
    {
        $validated = $request->validate([
            'question_id' => ['required', 'integer'],
            'answer' => ['required', 'string', 'max:1000'],
            'x' => ['required', 'numeric', 'between:0,1'],
            'y' => ['required', 'numeric', 'between:0,1'],
        ]);

        $result = DB::transaction(function () use ($validated, $session): array {
            $lockedSession = QuizSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedSession->student_id === Auth::id(), 403);
            abort_unless($lockedSession->status === 'active', 409, 'This quiz has already been submitted.');
            abort_unless($lockedSession->dart_mode === 'bonus_throw', 409, 'This quiz has no bonus-throw mode.');
            abort_unless(! $lockedSession->bonus_pending, 409, 'Complete the multiplier round first.');

            $question = $lockedSession->questions()->findOrFail($validated['question_id']);
            $answer = trim($validated['answer']);
            abort_unless(
                $question->isCorrectAnswer($answer),
                422,
                'A correct answer is required to earn a NODE dart bonus.'
            );

            $nodeBreakdown = $lockedSession->node_breakdown ?? [];
            $questionKey = (string) $question->id;
            if (! array_key_exists($questionKey, $nodeBreakdown)) {
                $nodeBreakdown[$questionKey] = DartScoring::fromCoordinates($validated['x'], $validated['y']);
            }

            $nodeBonus = array_sum(array_map('intval', $nodeBreakdown));
            $lockedSession->update([
                'node_breakdown' => $nodeBreakdown,
                'node_bonus' => $nodeBonus,
            ]);

            return [
                'question_node_bonus' => (int) $nodeBreakdown[$questionKey],
                'session_node_bonus' => $nodeBonus,
            ];
        });

        return response()->json([
            'success' => true,
            ...$result,
        ]);
    }

    public function submit(Request $request, QuizSession $session, AnalyticsService $analytics, QuizRewardService $rewards)
    {
        $submission = DB::transaction(function () use ($request, $session, $rewards): array {
            $lockedSession = QuizSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedSession->student_id === Auth::id(), 403);
            abort_unless($lockedSession->status === 'active', 409, 'This quiz has already been submitted.');
            if ($lockedSession->bonus_pending) {
                return [
                    'lockedSession' => $lockedSession,
                    'bonus_round_pending' => true,
                    'darts_available' => (int) $lockedSession->score,
                    'score' => (int) $lockedSession->score,
                    'total' => $lockedSession->questions()->count(),
                    'already_submitted' => true,
                ];
            }

            $validated = $request->validate([
                'answers' => ['required', 'array', 'min:1'],
                'answers.*' => ['present', 'nullable', 'string', 'max:1000'],
                'response_times' => ['sometimes', 'array'],
                'response_times.*' => ['nullable', 'integer', 'min:0', 'max:3600000'],
                'dart_throws' => ['sometimes', 'array', 'max:150'],
                'dart_throws.*.x' => ['required', 'numeric', 'between:0,1'],
                'dart_throws.*.y' => ['required', 'numeric', 'between:0,1'],
            ]);

            $questions = $lockedSession->questions()->get();
            $answers = $validated['answers'];
            $questionIds = $questions->modelKeys();

            if (count($answers) !== count($questionIds)
                || array_diff(array_map('strval', array_keys($answers)), array_map('strval', $questionIds))) {
                abort(422, 'Submit one answer for every question in this quiz.');
            }

            $score = 0;
            $nodeBonus = 0;
            $nodeBreakdown = [];
            $storedNodeBreakdown = $lockedSession->node_breakdown ?? [];
            foreach ($questions as $question) {
                $answer = $answers[$question->id] ?? null;
                $normalizedAnswer = trim((string) $answer);
                $normalizedOptions = array_map(
                    static fn ($option) => trim((string) $option),
                    $question->options ?? []
                );

                if ($normalizedAnswer === self::TIMEOUT_ANSWER) {
                    continue;
                }

                if ($question->question_type !== 'fill_in_the_blank'
                    && $normalizedAnswer !== ''
                    && ! in_array($normalizedAnswer, $normalizedOptions, true)) {
                    abort(422, 'A submitted answer is not one of the available options.');
                }

                $answers[$question->id] = $normalizedAnswer;
                $isCorrect = $question->isCorrectAnswer($normalizedAnswer);
                $score += (int) $isCorrect;
                if ($isCorrect && $lockedSession->dart_mode === 'answer_selector') {
                    $optionIndex = array_search($normalizedAnswer, $normalizedOptions, true);
                    if ($optionIndex !== false) {
                        $nodeBreakdown[(string) $question->id] = DartScoring::selectorPoints($optionIndex);
                    }
                } elseif ($isCorrect && $lockedSession->dart_mode === 'bonus_throw') {
                    $questionKey = (string) $question->id;
                    $throw = $validated['dart_throws'][(string) $question->id]
                        ?? $validated['dart_throws'][$question->id]
                        ?? null;
                    if (array_key_exists($questionKey, $storedNodeBreakdown)) {
                        $nodeBreakdown[$questionKey] = (int) $storedNodeBreakdown[$questionKey];
                    } elseif (is_array($throw) && isset($throw['x'], $throw['y'])) {
                        $nodeBreakdown[$questionKey] = DartScoring::fromCoordinates($throw['x'], $throw['y']);
                    }
                }
            }
            $nodeBonus = array_sum(array_map('intval', $nodeBreakdown));

            $bonusRoundPending = $lockedSession->dart_mode === 'multiplier_round' && $score > 0;
            $lockedSession->update([
                'score' => $score,
                'status' => $bonusRoundPending ? 'active' : 'completed',
                'answers' => $answers,
                'bonus_pending' => $bonusRoundPending,
                'node_bonus' => $bonusRoundPending ? 0 : $nodeBonus,
                'node_breakdown' => $bonusRoundPending ? [] : $nodeBreakdown,
            ]);
            $reward = null;
            if (! $bonusRoundPending) {
                $reward = $rewards->award(Auth::user(), $score, count($questionIds), $nodeBonus);
                $lockedSession->update(['node_earned' => $reward['node_awarded']]);
            }

            $submission = compact(
                'lockedSession',
                'questions',
                'answers',
                'score',
                'reward',
                'validated',
                'bonusRoundPending',
                'nodeBonus',
                'nodeBreakdown',
            );
            $submission['bonus_round_pending'] = $bonusRoundPending;
            $submission['darts_available'] = $score;
            $submission['total'] = count($questionIds);

            return $submission;
        });

        $session = $submission['lockedSession'];
        if ($submission['already_submitted'] ?? false) {
            return response()->json([
                'success' => true,
                'bonus_round' => true,
                'darts_available' => $submission['darts_available'] ?? $submission['score'],
                'score' => $submission['score'] ?? $session->score,
                'total' => $submission['total'] ?? $session->questions()->count(),
            ]);
        }
        $questions = $submission['questions'];
        $answers = $submission['answers'];
        $score = $submission['score'];
        $reward = $submission['reward'];
        $validated = $submission['validated'];

        foreach ($questions as $question) {
            $answer = (string) ($answers[$question->id] ?? '');
            $analytics->record([
                'user_id' => Auth::id(),
                'role' => Auth::user()->role,
                'session_id' => $session->id,
                'question_id' => $question->id,
                'topic' => $session->topic,
                'language' => $session->language,
                'event_type' => 'answer_submitted',
                'payload' => [
                    'selected_option' => $question->question_type === 'fill_in_the_blank'
                        || in_array($answer, ['', self::TIMEOUT_ANSWER], true)
                        ? null
                        : $answer,
                    'is_correct' => $question->isCorrectAnswer($answer),
                    'timed_out' => $answer === self::TIMEOUT_ANSWER,
                    'response_time_ms' => $validated['response_times'][$question->id] ?? null,
                ],
            ]);
        }
        if ($submission['bonus_round_pending']) {
            return response()->json([
                'success' => true,
                'bonus_round' => true,
                'darts_available' => $submission['darts_available'],
                'score' => $score,
                'total' => $questions->count(),
            ]);
        }

        $analytics->record([
            'user_id' => Auth::id(),
            'role' => Auth::user()->role,
            'session_id' => $session->id,
            'topic' => $session->topic,
            'language' => $session->language,
            'event_type' => 'attempt_completed',
            'payload' => [
                'score' => $score,
                'question_count' => $questions->count(),
                'attempt_type' => 'self_study',
                'node_bonus' => $submission['nodeBonus'],
            ],
        ]);

        return response()->json([
            'success' => true,
            'score' => $score,
            'total' => $questions->count(),
            'correct_answer_points' => $score,
            'node_bonus' => $submission['nodeBonus'],
            'node_earned' => $reward['node_awarded'],
            'node_balance' => $reward['total_node'],
            'redirect_url' => route('student.results', $session),
        ]);
    }

    public function finishDartBonus(Request $request, QuizSession $session, AnalyticsService $analytics, QuizRewardService $rewards)
    {
        $validated = $request->validate([
            'dart_throws' => ['required', 'array'],
            'dart_throws.*.x' => ['required', 'numeric', 'between:0,1'],
            'dart_throws.*.y' => ['required', 'numeric', 'between:0,1'],
        ]);
        $result = DB::transaction(function () use ($session, $validated, $rewards): array {
            $lockedSession = QuizSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedSession->student_id === Auth::id(), 403);
            abort_unless(
                $lockedSession->type === 'self_study'
                    && $lockedSession->dart_mode === 'multiplier_round'
                    && $lockedSession->bonus_pending
                    && $lockedSession->status === 'active',
                409,
                'The bonus round is not pending.'
            );

            $questions = $lockedSession->questions()->get();
            $answers = $lockedSession->answers ?? [];
            $correctQuestions = $questions->filter(function ($question) use ($answers) {
                $answer = (string) ($answers[(string) $question->id] ?? '');

                return $question->isCorrectAnswer($answer);
            });
            abort_unless(
                count($validated['dart_throws']) === $correctQuestions->count(),
                422,
                'Throw exactly one dart for each correct answer.'
            );

            $nodeBreakdown = [];
            foreach ($correctQuestions->values() as $index => $question) {
                $throw = $validated['dart_throws'][$index];
                $nodeBreakdown[(string) $question->id] = DartScoring::fromCoordinates($throw['x'], $throw['y']);
            }
            $nodeBonus = array_sum(array_map('intval', $nodeBreakdown));
            $reward = $rewards->award(Auth::user(), (int) $lockedSession->score, $questions->count(), $nodeBonus);
            $lockedSession->update([
                'status' => 'completed',
                'bonus_pending' => false,
                'node_bonus' => $nodeBonus,
                'node_earned' => $reward['node_awarded'],
                'node_breakdown' => $nodeBreakdown,
            ]);

            return [
                'score' => (int) $lockedSession->score,
                'total' => $questions->count(),
                'node_bonus' => $nodeBonus,
                'node_breakdown' => $nodeBreakdown,
                'reward' => $reward,
            ];
        });

        $analytics->record([
            'user_id' => Auth::id(),
            'role' => Auth::user()->role,
            'session_id' => $session->id,
            'topic' => $session->topic,
            'language' => $session->language,
            'event_type' => 'attempt_completed',
            'payload' => [
                'score' => $result['score'],
                'question_count' => $result['total'],
                'attempt_type' => 'self_study',
                'node_bonus' => $result['node_bonus'],
            ],
        ]);

        return response()->json([
            'success' => true,
            'score' => $result['score'],
            'total' => $result['total'],
            'correct_answer_points' => $result['score'],
            'node_bonus' => $result['node_bonus'],
            'node_earned' => $result['reward']['node_awarded'],
            'node_balance' => $result['reward']['total_node'],
            'redirect_url' => route('student.results', $session),
        ]);
    }
}
