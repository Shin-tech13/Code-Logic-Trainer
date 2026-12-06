<?php

namespace App\Http\Controllers;

use App\Exceptions\InvalidQuizOutputException;
use App\Exceptions\QuizGenerationCancelledException;
use App\Exceptions\QuizProviderConfigurationException;
use App\Exceptions\QuizProviderException;
use App\Models\QuestionReport;
use App\Models\Quiz;
use App\Models\UploadedFile;
use App\Services\DocumentQuizGenerationService;
use App\Services\GeminiQuizService;
use App\Support\QuestionTimer;
use Illuminate\Contracts\Cache\LockTimeoutException;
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

class ProfessorQuizController extends Controller
{
    protected GeminiQuizService $gemini;

    protected DocumentQuizGenerationService $documentQuizGenerator;

    public function __construct(
        GeminiQuizService $gemini,
        DocumentQuizGenerationService $documentQuizGenerator,
    ) {
        $this->gemini = $gemini;
        $this->documentQuizGenerator = $documentQuizGenerator;
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'language' => ['nullable', Rule::in(array_column(config('languages.options'), 'value'))],
        ]);
        $quizzes = Quiz::where('professor_id', Auth::id())
            ->when($filters['language'] ?? null, fn ($query, $language) => $query->where('language', $language))
            ->withCount('questions')
            ->latest()
            ->get();
        $generationRequestId = (string) Str::uuid();
        $programmingLanguageOptions = config('languages.options');
        $savedPdfs = UploadedFile::query()
            ->where('professor_id', Auth::id())
            ->whereNotNull('file_path')
            ->latest()
            ->get(['id', 'original_name', 'file_size', 'page_count', 'created_at']);

        return view('professor.dashboard', compact(
            'quizzes',
            'generationRequestId',
            'programmingLanguageOptions',
            'savedPdfs',
            'filters',
        ));
    }

    // The dashboard submits this upload with fetch and expects JSON.
    public function uploadAndGenerate(Request $request)
    {
        set_time_limit(300);
        ignore_user_abort(true);
        $uploaded = null;
        $createdUpload = false;
        $requestId = (string) Str::uuid();
        $failureStage = 'validation';

        try {
            $request->merge([
                'seconds_per_question' => QuestionTimer::normalize($request->input('seconds_per_question')),
                'timer_enabled' => $request->boolean('timer_enabled', true),
                'language' => $request->input('language', 'General / Multi-Language'),
            ]);

            $validated = $request->validate([
                'pdf' => ['nullable', 'required_without:saved_pdf_id', 'file', 'mimes:pdf', 'max:20480'],
                'saved_pdf_id' => ['nullable', 'required_without:pdf', 'integer'],
                'title' => ['required', 'string', 'max:255'],
                'language' => ['required', 'string', Rule::in(array_column(config('languages.options'), 'value'))],
                'count' => ['nullable', 'integer', 'min:0', 'max:150'],
                'description' => ['nullable', 'string', 'max:1000'],
                'quiz_format' => ['required', 'in:multiple_choice,fill_in_the_blank'],
                'seconds_per_question' => ['required', 'integer', 'between:1,100'],
                'timer_enabled' => ['required', 'boolean'],
                'dart_mode' => ['nullable', Rule::in(['bonus_throw', 'answer_selector', 'multiplier_round'])],
                'idempotency_key' => ['required', 'uuid'],
            ]);
            if (($validated['dart_mode'] ?? null) === 'answer_selector'
                && $validated['quiz_format'] !== 'multiple_choice') {
                throw ValidationException::withMessages([
                    'dart_mode' => 'Answer selector mode requires multiple-choice questions.',
                ]);
            }

            $cacheKey = 'professor-document-quiz:'.hash(
                'sha256',
                Auth::id().'|'.$validated['idempotency_key'],
            );
            $cancelKey = $cacheKey.':cancel';
            Cache::forget($cancelKey);

            return Cache::lock($cacheKey.':lock', 300)->block(240, function () use (
                $request,
                $validated,
                $cacheKey,
                $cancelKey,
                $requestId,
                &$uploaded,
                &$createdUpload,
                &$failureStage,
            ) {
                $cached = Cache::get($cacheKey);
                if (is_array($cached)) {
                    if (($cached['status'] ?? null) === 'complete'
                        && is_array($cached['response'] ?? null)
                        && Quiz::query()
                            ->whereKey($cached['quiz_id'] ?? null)
                            ->where('professor_id', Auth::id())
                            ->exists()) {
                        return response()->json($cached['response']);
                    }

                    return response()->json([
                        'success' => false,
                        'message' => 'This request is already being processed or was completed. Refresh the dashboard before starting another quiz.',
                    ], 409);
                }

                if (! Cache::put($cacheKey, ['status' => 'processing'], now()->addDay())) {
                    throw new RuntimeException('Quiz request deduplication is unavailable.');
                }

                try {
                    $this->ensureGenerationActive($cancelKey);
                    $failureStage = 'file_storage';
                    if (! empty($validated['saved_pdf_id'])) {
                        $uploaded = UploadedFile::query()
                            ->where('professor_id', Auth::id())
                            ->findOrFail($validated['saved_pdf_id']);
                        $path = $uploaded->file_path;
                    } else {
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

                        $uploaded = UploadedFile::create([
                            'professor_id' => Auth::id(),
                            'file_path' => $path,
                            'original_name' => $file->getClientOriginalName(),
                            'file_size' => $file->getSize(),
                            'page_count' => $this->countPdfPages(file_get_contents($file->getRealPath()) ?: ''),
                            'status' => 'pending',
                        ]);
                        $createdUpload = true;
                    }

                    $failureStage = 'pdf_extraction';
                    $this->ensureGenerationActive($cancelKey);
                    $text = $this->gemini->extractPdfText(Storage::disk('local')->path($path));
                    if (! is_string($text) || trim($text) === '') {
                        throw new RuntimeException('The PDF contains no extractable text.');
                    }
                    $this->ensureGenerationActive($cancelKey);

                    $failureStage = 'quiz_generation';
                    $questions = $this->documentQuizGenerator->generate(
                        $text,
                        isset($validated['count']) && (int) $validated['count'] > 0
                            ? (int) $validated['count']
                            : null,
                        $validated['quiz_format'],
                        $requestId,
                    );
                    $this->ensureGenerationActive($cancelKey);

                    $failureStage = 'persistence';
                    $quiz = DB::transaction(function () use ($validated, $uploaded, $questions) {
                        $quiz = Quiz::create([
                            'professor_id' => Auth::id(),
                            'title' => $validated['title'],
                            'description' => $validated['description'] ?? null,
                            'language' => $validated['language'],
                            'source_file_id' => $uploaded->id,
                            'question_count' => count($questions),
                            'seconds_per_question' => $validated['seconds_per_question'],
                            'timer_enabled' => $validated['timer_enabled'],
                            'dart_mode' => $validated['dart_mode'] ?? null,
                            'status' => 'ready',
                            'quiz_format' => $validated['quiz_format'],
                        ]);

                        foreach ($questions as $question) {
                            $quiz->questions()->create($question);
                        }

                        if ($uploaded->status !== 'processed') {
                            $uploaded->update(['status' => 'processed']);
                        }

                        return $quiz;
                    });

                    $responseData = [
                        'success' => true,
                        'quiz_id' => $quiz->id,
                        'question_count' => $quiz->question_count,
                        'quiz_format' => $quiz->quiz_format,
                        'seconds_per_question' => $quiz->seconds_per_question,
                        'redirect_url' => route('professor.quizzes.show', $quiz->id),
                    ];

                    try {
                        $cached = Cache::put($cacheKey, [
                            'status' => 'complete',
                            'quiz_id' => $quiz->id,
                            'response' => $responseData,
                        ], now()->addDay());
                        if (! $cached) {
                            Log::channel('stderr')->error('Quiz generation idempotency result could not be cached.', [
                                'exception_class' => RuntimeException::class,
                                'request_id' => $requestId,
                            ]);
                        }
                    } catch (Throwable $cacheException) {
                        Log::channel('stderr')->error('Quiz generation idempotency result could not be cached.', [
                            'exception_class' => $cacheException::class,
                            'request_id' => $requestId,
                        ]);
                    }

                    return response()->json($responseData);
                } catch (Throwable $exception) {
                    Cache::forget($cacheKey);
                    throw $exception;
                }
            });
        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Please correct the highlighted upload details.',
                'errors' => $e->errors(),
            ], 422);
        } catch (LockTimeoutException) {
            return response()->json([
                'success' => false,
                'message' => 'This quiz request is still processing. Please wait and try again.',
            ], 409);
        } catch (QuizGenerationCancelledException) {
            return response()->json([
                'success' => false,
                'cancelled' => true,
                'message' => 'Quiz generation was stopped. Your PDF remains available in saved PDFs.',
            ], 409);
        } catch (Throwable $e) {
            $diagnostic = array_filter([
                'provider' => $e instanceof QuizProviderException
                    ? $e->providerName
                    : ($e instanceof QuizProviderConfigurationException || $e instanceof InvalidQuizOutputException
                        ? $e->providerName
                        : null),
                'exception_class' => $e::class,
                'configuration_reason' => $e instanceof QuizProviderConfigurationException
                    ? $e->reasonCode
                    : null,
                'setting_name' => $e instanceof QuizProviderConfigurationException
                    ? $e->settingName
                    : null,
                'provider_http_status' => $e instanceof QuizProviderException
                    ? $e->httpStatus
                    : null,
                'provider_error_code' => $e instanceof QuizProviderException
                    ? $e->providerErrorCode
                    : null,
                'request_id' => $requestId,
            ], static fn ($value) => $value !== null);
            Log::channel('stderr')->error('PDF quiz generation failed.', $diagnostic);

            if (isset($uploaded)) {
                if ($createdUpload) {
                    $uploaded->update(['status' => 'failed']);
                }
            }

            $message = match (true) {
                $failureStage === 'pdf_extraction' && $e instanceof QuizProviderConfigurationException => 'Quiz generation is not available because a provider is not configured correctly. Please contact an administrator.',
                $failureStage === 'pdf_extraction' && $e instanceof QuizProviderException => $e->transient
                    ? 'Quiz generation is temporarily unavailable. Please try again later.'
                    : 'Quiz generation is not available because a provider is not configured correctly. Please contact an administrator.',
                $failureStage === 'pdf_extraction' && $e instanceof RuntimeException => 'This PDF contains little or no readable text. It may be scanned or image-only. Try a searchable PDF or switch to a topic quiz.',
                $failureStage === 'pdf_extraction' && ! $e instanceof QuizProviderException && ! $e instanceof QuizProviderConfigurationException => 'The PDF could not be read. It may be corrupted or password-protected. Try another PDF.',
                $e instanceof QuizProviderConfigurationException,
                $e instanceof QuizProviderException && ! $e->transient => 'Quiz generation is not available because a provider is not configured correctly. Please contact an administrator.',
                $e instanceof InvalidQuizOutputException => 'The AI returned quiz data that could not be validated. Try a shorter or clearer PDF.',
                $e instanceof QuizProviderException => 'Quiz generation is temporarily unavailable. Please try again later.',
                default => 'Quiz generation could not be completed. Check the PDF and try again later.',
            };

            $status = $e instanceof QuizProviderConfigurationException
                || ($e instanceof QuizProviderException && $e->transient)
                ? 503
                : 502;

            return response()->json([
                'success' => false,
                'message' => $message,
                'request_id' => $requestId,
            ], $status);
        } finally {
            if (isset($cancelKey)) {
                Cache::forget($cancelKey);
            }
        }
    }

    public function cancelGeneration(Request $request)
    {
        $validated = $request->validate(['idempotency_key' => ['required', 'uuid']]);
        $cacheKey = 'professor-document-quiz:'.hash(
            'sha256',
            Auth::id().'|'.$validated['idempotency_key'],
        );
        Cache::put($cacheKey.':cancel', true, now()->addMinutes(10));

        return response()->json(['cancelled' => true]);
    }

    private function ensureGenerationActive(string $cancelKey): void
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

    public function show(Quiz $quiz)
    {
        if ($quiz->professor_id !== Auth::id()) {
            abort(403);
        }

        $quiz->load('questions');
        $openQuestionReportCount = QuestionReport::query()
            ->where('quiz_id', $quiz->id)
            ->where('status', 'open')
            ->count();

        return view('professor.quiz-show', compact('quiz', 'openQuestionReportCount'));
    }

    public function updateSettings(Request $request, Quiz $quiz)
    {
        abort_unless($quiz->professor_id === Auth::id(), 403);

        $request->merge([
            'seconds_per_question' => QuestionTimer::normalize($request->input('seconds_per_question')),
            'timer_enabled' => $request->boolean('timer_enabled', $quiz->timer_enabled),
            'description' => $request->input('description', $quiz->description),
            'language' => $request->input('language', $quiz->language ?? 'PHP'),
            'dart_mode' => $request->input('dart_mode', $quiz->dart_mode),
        ]);

        $validated = $request->validate([
            'seconds_per_question' => ['required', 'integer', 'between:1,100'],
            'timer_enabled' => ['required', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
            'language' => ['required', Rule::in(array_column(config('languages.options'), 'value'))],
            'dart_mode' => ['nullable', Rule::in(['bonus_throw', 'answer_selector', 'multiplier_round'])],
        ]);
        if (($validated['dart_mode'] ?? null) === 'answer_selector'
            && ($quiz->quiz_format ?? 'multiple_choice') !== 'multiple_choice') {
            throw ValidationException::withMessages([
                'dart_mode' => 'Answer selector mode requires multiple-choice questions.',
            ]);
        }

        $quiz->update([
            'seconds_per_question' => $validated['seconds_per_question'],
            'timer_enabled' => $validated['timer_enabled'],
            'description' => $validated['description'] ?? null,
            'language' => $validated['language'],
            'dart_mode' => $validated['dart_mode'] ?? null,
        ]);

        return back()->with('status', 'Quiz settings saved.');
    }

    public function destroy(Quiz $quiz)
    {
        if ($quiz->professor_id !== Auth::id()) {
            abort(403);
        }

        $quiz->delete();

        return back()->with('status', 'Quiz deleted.');
    }
}
