<?php

namespace App\Services;

use App\Models\AnalyticsEvent;
use App\Models\Classroom;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\SessionParticipant;
use App\Models\User;
use App\Models\WhitelistedStudent;
use App\Support\KnowledgeLevel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnalyticsService
{
    public const MIN_COHORT_SIZE = 5;

    private const EVENT_TYPES = [
        'question_shown',
        'answer_submitted',
        'answer_changed',
        'attempt_completed',
        'tab_switched',
        'challenge_run',
    ];

    public function record(array $event): void
    {
        if (! in_array($event['event_type'] ?? null, self::EVENT_TYPES, true)) {
            throw new \InvalidArgumentException('Unsupported analytics event type.');
        }

        $event['occurred_at'] = $event['occurred_at'] ?? now();
        $event['payload'] = $event['payload'] ?? [];

        dispatch(function () use ($event): void {
            try {
                AnalyticsEvent::query()->create($event);
            } catch (Throwable $exception) {
                Log::warning('Analytics event could not be recorded.', [
                    'event_type' => $event['event_type'],
                    'exception_class' => $exception::class,
                ]);
            }
        })->afterResponse();
    }

    public function professorReport(User $professor, Quiz $quiz, array $filters = []): array
    {
        abort_unless($quiz->professor_id === $professor->id, 403);

        $classroom = null;
        if (! empty($filters['class_id'])) {
            $classroom = Classroom::query()
                ->where('professor_id', $professor->id)
                ->findOrFail($filters['class_id']);
        }

        $managedStudentIds = $this->managedStudentIds($professor, $classroom);
        $sessions = QuizSession::query()
            ->where('quiz_id', $quiz->id)
            ->where('professor_id', $professor->id)
            ->where('type', 'live')
            ->with(['participants.student', 'participants' => function ($query) use ($managedStudentIds, $filters) {
                $query->whereIn('student_id', $managedStudentIds);
                if (! empty($filters['date_from'])) {
                    $query->whereDate('joined_at', '>=', $filters['date_from']);
                }
                if (! empty($filters['date_to'])) {
                    $query->whereDate('joined_at', '<=', $filters['date_to']);
                }
            }])
            ->get();

        $participants = $sessions->flatMap->participants;
        $joinedCount = $participants->count();
        $completed = $participants->where('status', 'completed');
        $completedCount = $completed->count();
        $completedStudentCount = $completed->pluck('student_id')->unique()->count();
        $questionCount = $quiz->questions()->count();
        $scorePercentages = $completed->map(
            fn (SessionParticipant $participant) => $questionCount > 0
                ? ($participant->score / $questionCount) * 100
                : 0
        );

        $orderedAttempts = $completed
            ->sortBy(fn (SessionParticipant $participant) => $participant->updated_at?->getTimestamp() ?? 0)
            ->groupBy('student_id');
        $firstScores = $orderedAttempts->map(fn (Collection $attempts) => $this->scorePercent($attempts->first(), $questionCount));
        $latestScores = $orderedAttempts->map(fn (Collection $attempts) => $this->scorePercent($attempts->last(), $questionCount));

        $events = AnalyticsEvent::query()
            ->join('session_participants as analytics_participants', function ($join) {
                $join->on('analytics_participants.quiz_session_id', '=', 'analytics_events.session_id')
                    ->on('analytics_participants.student_id', '=', 'analytics_events.user_id');
            })
            ->where('analytics_events.quiz_id', $quiz->id)
            ->whereIn('analytics_events.session_id', $sessions->modelKeys())
            ->whereIn('analytics_events.user_id', $managedStudentIds)
            ->when(! empty($filters['date_from']), fn ($query) => $query->whereDate('analytics_participants.joined_at', '>=', $filters['date_from']))
            ->when(! empty($filters['date_to']), fn ($query) => $query->whereDate('analytics_participants.joined_at', '<=', $filters['date_to']))
            ->get([
                'analytics_events.question_id',
                'analytics_events.session_id',
                'analytics_events.user_id',
                'analytics_events.event_type',
                'analytics_events.payload',
            ]);

        $submittedEvents = $events->where('event_type', 'answer_submitted');
        $responseTimes = $submittedEvents->map(fn (AnalyticsEvent $event) => data_get($event->payload, 'response_time_ms'))
            ->filter(fn ($time) => is_numeric($time))
            ->values();

        $questions = $quiz->questions()->get();
        $studentBreakdown = $completed
            ->groupBy('student_id')
            ->map(function (Collection $attempts) use ($questions): array {
                $latest = $attempts->sortBy('updated_at')->last();
                $answers = $latest->answers ?? [];
                $missed = $questions->values()->filter(function ($question) use ($answers): bool {
                    $answer = $answers[(string) $question->id] ?? $answers[$question->id] ?? null;

                    return ! is_string($answer) || ! $question->isCorrectAnswer($answer);
                });
                $areas = $missed->map(function ($question, int $index): string {
                    $topic = $question->getAttribute('topic');

                    return is_string($topic) && trim($topic) !== ''
                        ? trim($topic)
                        : 'Q'.($index + 1).': '.mb_strimwidth(strip_tags($question->question_text), 0, 64, '…');
                })->unique()->take(3)->values();
                $accuracy = $questions->count() > 0
                    ? round(((int) $latest->score / $questions->count()) * 100, 1)
                    : 0;
                $level = KnowledgeLevel::forAccuracy($accuracy);

                return [
                    'student_id' => $latest->student_id,
                    'name' => $latest->student?->name ?? 'Student '.$latest->student_id,
                    'attempts' => $attempts->count(),
                    'accuracy' => $accuracy,
                    'knowledge_level_key' => $level['key'],
                    'knowledge_level' => $level['label'],
                    'what_to_improve' => $areas->isEmpty() ? 'None' : $areas->join('; '),
                ];
            })
            ->sortBy(fn (array $student) => mb_strtolower($student['name']))
            ->values();
        $studentLevelCounts = $studentBreakdown
            ->countBy('knowledge_level_key')
            ->all();
        $questionMetrics = $questions->map(function ($question) use ($participants, $events) {
            $responses = $participants
                ->filter(fn (SessionParticipant $participant) => $participant->status === 'completed')
                ->map(fn (SessionParticipant $participant) => [
                    'student_id' => $participant->student_id,
                    'answer' => data_get($participant->answers, (string) $question->id),
                ])
                ->filter(fn (array $response) => $response['answer'] !== null)
                ->values();
            $respondentCount = $responses->pluck('student_id')->unique()->count();
            $responseCount = $responses->count();
            $answers = $responses->pluck('answer');
            $correctCount = $answers->filter(fn ($answer) => $question->isCorrectAnswer((string) $answer))->count();
            $skippedCount = $answers->filter(fn ($answer) => in_array($answer, ['', '__time_expired__'], true))->count();
            $distractors = $answers
                ->filter(fn ($answer) => $answer !== '' && $answer !== '__time_expired__' && ! $question->isCorrectAnswer((string) $answer))
                ->countBy()
                ->sortDesc();
            $mostChosenDistractor = $distractors->isEmpty() ? null : $distractors->keys()->first();
            $distractorCount = $mostChosenDistractor === null ? 0 : $distractors->first();

            $questionEvents = $events->where('question_id', $question->id);
            $times = $questionEvents
                ->where('event_type', 'answer_submitted')
                ->map(fn (AnalyticsEvent $event) => data_get($event->payload, 'response_time_ms'))
                ->filter(fn ($time) => is_numeric($time))
                ->values();
            $changedQuestionEvents = $questionEvents
                ->where('event_type', 'answer_changed')
                ->unique(fn (AnalyticsEvent $event) => $event->session_id.'|'.$event->user_id)
                ->count();
            $suppressed = $respondentCount < self::MIN_COHORT_SIZE;

            return [
                'id' => $question->id,
                'snippet' => mb_strimwidth(strip_tags($question->question_text), 0, 100, '…'),
                'respondents' => $respondentCount,
                'accuracy' => $suppressed || $responseCount === 0 ? null : round(($correctCount / $responseCount) * 100, 1),
                'skip_timeout' => $suppressed || $responseCount === 0 ? null : round(($skippedCount / $responseCount) * 100, 1),
                'answer_change_rate' => $suppressed || $responseCount === 0 ? null : round(($changedQuestionEvents / $responseCount) * 100, 1),
                'median_seconds' => $suppressed ? null : $this->median($times->map(fn ($time) => ((float) $time) / 1000)),
                'distractor' => $suppressed ? null : $mostChosenDistractor,
                'distractor_rate' => $suppressed || $responseCount === 0 ? null : round(($distractorCount / $responseCount) * 100, 1),
                'confusing' => ! $suppressed
                    && (($responseCount > 0 && ($correctCount / $responseCount) < 0.6)
                        || ($responseCount > 0 && ($distractorCount / $responseCount) > 0.25)),
                'suppressed' => $suppressed,
            ];
        });
        $hardestQuestions = $questionMetrics
            ->filter(fn (array $question) => ! $question['suppressed'] && $question['accuracy'] !== null)
            ->sortBy(fn (array $question) => $question['accuracy'])
            ->take(3)
            ->values();
        $followUpSuppressed = $completedStudentCount < self::MIN_COHORT_SIZE;
        $studentsToFollowUp = $followUpSuppressed
            ? collect()
            : $studentBreakdown
                ->where('knowledge_level_key', 'needs_improvement')
                ->take(5)
                ->values();

        $topicMastery = $this->topicMastery($managedStudentIds, $filters);
        $tabSwitchCount = $participants->sum('tab_switch_count');

        return [
            'quiz' => $quiz,
            'filters' => $filters,
            'classrooms' => $professor->classrooms()->orderBy('title')->get(['id', 'title']),
            'participation' => [
                'joined' => $joinedCount,
                'completed' => $completedCount,
                'completion_rate' => $joinedCount > 0 ? round(($completedCount / $joinedCount) * 100, 1) : null,
                'label' => 'completed participants / joined participants',
            ],
            'score' => [
                'mean' => $scorePercentages->isEmpty() ? null : round($scorePercentages->avg(), 1),
                'median' => $this->median($scorePercentages),
                'first_mean' => $firstScores->isEmpty() ? null : round($firstScores->avg(), 1),
                'latest_mean' => $latestScores->isEmpty() ? null : round($latestScores->avg(), 1),
            ],
            'median_response_seconds' => $this->median($responseTimes->map(fn ($time) => ((float) $time) / 1000)),
            'tab_switch_count' => $tabSwitchCount,
            'score_distribution' => $completedStudentCount < self::MIN_COHORT_SIZE
                ? null
                : $this->scoreDistribution($scorePercentages),
            'score_distribution_suppressed' => $completedStudentCount < self::MIN_COHORT_SIZE,
            'questions' => $questionMetrics,
            'topic_mastery' => $topicMastery,
            'attention' => [
                'unfinished_count' => max(0, $joinedCount - $completedCount),
                'hardest_questions' => $hardestQuestions,
                'students_to_follow_up' => $studentsToFollowUp,
                'follow_up_suppressed' => $followUpSuppressed,
            ],
            'student_breakdown' => $studentBreakdown,
            'student_level_counts' => [
                'needs_improvement' => $studentLevelCounts['needs_improvement'] ?? 0,
                'beginner' => $studentLevelCounts['beginner'] ?? 0,
                'intermediate' => $studentLevelCounts['intermediate'] ?? 0,
                'advanced' => $studentLevelCounts['advanced'] ?? 0,
            ],
        ];
    }

    public function studentProgress(
        User $student,
        bool $includeMissedTopics = false,
        ?User $professor = null,
    ): array
    {
        $selfStudy = collect();
        $selfStudyStartedCount = 0;
        if ($professor === null) {
            $selfStudy = QuizSession::query()
                ->where('student_id', $student->id)
                ->where('type', 'self_study')
                ->where('status', 'completed')
                ->withCount('questions')
                ->with('questions')
                ->orderBy('updated_at')
                ->get();
            $selfStudyStartedCount = QuizSession::query()
                ->where('student_id', $student->id)
                ->where('type', 'self_study')
                ->count();
        }

        $liveParticipantQuery = SessionParticipant::query()
            ->where('student_id', $student->id)
            ->where('status', 'completed')
            ->whereHas('quizSession', fn ($query) => $query
                ->when($professor !== null, fn ($query) => $query->where('professor_id', $professor->id)))
            ->with('quizSession.quiz.questions')
            ->orderBy('updated_at');
        $liveParticipants = $liveParticipantQuery->get();

        $attempts = $selfStudy->map(fn (QuizSession $session) => [
            'id' => $session->id,
            'type' => 'self_study',
            'label' => trim(($session->language ?? '').' · '.($session->topic ?? ''), ' ·'),
            'language' => $session->language ?? 'Other',
            'topic' => $session->topic ?? 'Other',
            'score' => $this->scorePercent($session, $session->questions_count),
            'taken_at' => $session->updated_at,
        ])->concat($liveParticipants->map(fn (SessionParticipant $participant) => [
            'id' => $participant->id,
            'type' => 'live',
            'label' => $participant->quizSession?->quiz?->title ?? 'Live assessment',
            'language' => $participant->quizSession?->quiz?->language ?? 'General / Multi-Language',
            'topic' => $participant->quizSession?->quiz?->title ?? 'Live assessment',
            'score' => $this->scorePercent($participant, $participant->quizSession?->quiz?->questions->count() ?? 0),
            'taken_at' => $participant->updated_at,
        ]))->sortBy('taken_at')->values();
        $missedTopics = $includeMissedTopics
            ? $this->missedTopics($selfStudy, $liveParticipants)
            : collect();

        $studentEvents = AnalyticsEvent::query()
            ->where('user_id', $student->id)
            ->whereIn('event_type', $professor === null
                ? ['answer_submitted', 'challenge_run']
                : ['answer_submitted'])
            ->when($professor !== null, fn ($query) => $query->whereIn(
                'session_id',
                $liveParticipants->pluck('quiz_session_id')->unique()->all(),
            ))
            ->orderBy('occurred_at')
            ->get(['session_id', 'event_type', 'topic', 'language', 'payload', 'occurred_at']);
        $challengeEvents = $studentEvents->where('event_type', 'challenge_run')->values();
        $answerEvents = $studentEvents->where('event_type', 'answer_submitted')->values();
        $masteryRecords = $attempts->concat($challengeEvents->map(fn (AnalyticsEvent $event) => [
            'language' => $event->language ?? 'PHP',
            'topic' => data_get($event->payload, 'concept', $event->topic ?? 'Other'),
            'score' => data_get($event->payload, 'passed') === true ? 100 : 0,
            'type' => 'challenge',
        ]));

        $mastery = $masteryRecords
            ->groupBy(fn (array $attempt) => $attempt['language'].'|'.$attempt['topic'])
            ->map(function (Collection $group) {
                return [
                    'language' => $group->first()['language'],
                    'topic' => $group->first()['topic'],
                    'accuracy' => round($group->avg('score'), 1),
                    'attempts' => $group->count(),
                    'sources' => $group->pluck('type')->unique()->values(),
                ];
            })->values();

        $challengeGroups = $challengeEvents->groupBy(fn (AnalyticsEvent $event) => data_get($event->payload, 'difficulty', 'beginner'));
        $challengeDifficulty = $challengeGroups->map(fn (Collection $group, string $difficulty) => [
            'difficulty' => ucfirst($difficulty),
            'pass_rate' => round(($group->filter(fn (AnalyticsEvent $event) => data_get($event->payload, 'passed') === true)->count() / max(1, $group->count())) * 100, 1),
            'runs' => $group->count(),
        ])->values();
        $quizDifficultyScores = $selfStudy
            ->groupBy(fn (QuizSession $session) => $session->difficulty ?? 'intermediate')
            ->map(function (Collection $sessions, string $difficulty): array {
                $scores = $sessions->map(
                    fn (QuizSession $session) => $this->scorePercent($session, $session->questions_count),
                );

                return [
                    'key' => $difficulty,
                    'difficulty' => ucfirst($difficulty),
                    'attempts' => $scores->count(),
                    'average_score' => round($scores->avg(), 1),
                    'strong_score_rate' => round(($scores->filter(fn (float $score) => $score >= 80)->count() / $scores->count()) * 100, 1),
                ];
            })->values();
        $challengeConcepts = $challengeEvents->groupBy(fn (AnalyticsEvent $event) => $event->topic ?? 'Other')
            ->map(fn (Collection $group, string $concept) => [
                'concept' => $concept,
                'pass_rate' => round(($group->filter(fn (AnalyticsEvent $event) => data_get($event->payload, 'passed') === true)->count() / max(1, $group->count())) * 100, 1),
                'runs' => $group->count(),
            ])->values();
        $failures = $challengeEvents
            ->filter(fn (AnalyticsEvent $event) => data_get($event->payload, 'passed') !== true)
            ->map(fn (AnalyticsEvent $event) => data_get($event->payload, 'failed_test_category', 'edge_case_assertion_failure'))
            ->countBy()
            ->sortDesc()
            ->take(4);

        $weakestTopic = $mastery->sortBy('accuracy')->first();
        $overallAccuracy = $attempts->isEmpty() ? null : round($attempts->avg('score'), 1);
        $bestAttempt = $attempts->sortByDesc('score')->first();
        $bestTopicAttempt = $attempts
            ->where('type', 'self_study')
            ->sortByDesc('score')
            ->first();
        $today = today();
        $currentWeekStart = $today->copy()->subDays(6)->startOfDay();
        $previousWeekStart = $today->copy()->subDays(13)->startOfDay();
        $currentWeekAttempts = $attempts->filter(
            fn (array $attempt) => $attempt['taken_at'] && $attempt['taken_at']->greaterThanOrEqualTo($currentWeekStart)
        );
        $previousWeekAttempts = $attempts->filter(
            fn (array $attempt) => $attempt['taken_at']
                && $attempt['taken_at']->greaterThanOrEqualTo($previousWeekStart)
                && $attempt['taken_at']->lessThan($currentWeekStart)
        );
        $activityCounts = [];
        foreach ($attempts as $attempt) {
            if ($attempt['taken_at']) {
                $date = $attempt['taken_at']->toDateString();
                $activityCounts[$date] = ($activityCounts[$date] ?? 0) + 1;
            }
        }
        foreach ($challengeEvents as $event) {
            $date = $event->occurred_at->toDateString();
            $activityCounts[$date] = ($activityCounts[$date] ?? 0) + 1;
        }
        $heatmapStart = $today->copy()->startOfWeek()->subWeeks(11);
        $activityHeatmap = collect(range(0, 83))
            ->map(function (int $offset) use ($heatmapStart, $today, $activityCounts): array {
                $date = $heatmapStart->copy()->addDays($offset);
                $dateString = $date->toDateString();

                return [
                    'date' => $dateString,
                    'count' => $activityCounts[$dateString] ?? 0,
                    'future' => $date->greaterThan($today),
                    'label' => $date->format('D, M j'),
                ];
            });
        $answerResponseTimes = $answerEvents
            ->map(fn (AnalyticsEvent $event) => data_get($event->payload, 'response_time_ms'))
            ->filter(fn ($time) => is_numeric($time))
            ->map(fn ($time) => (float) $time);
        $medianResponseMs = $this->median($answerResponseTimes);
        $medianResponseSeconds = $medianResponseMs === null ? null : $medianResponseMs / 1000;

        $attemptSequences = $selfStudy->map(fn (QuizSession $session) => [
            'taken_at' => $session->updated_at,
            'questions' => $session->questions->sortBy('id'),
            'answers' => $session->answers ?? [],
        ])->concat($liveParticipants->map(fn (SessionParticipant $participant) => [
            'taken_at' => $participant->updated_at,
            'questions' => $participant->quizSession?->quiz?->questions?->sortBy('id') ?? collect(),
            'answers' => $participant->answers ?? [],
        ]))->sortBy('taken_at');
        $currentCorrectStreak = 0;
        $longestCorrectStreak = 0;
        foreach ($attemptSequences as $sequence) {
            foreach ($sequence['questions'] as $question) {
                $answer = $sequence['answers'][(string) $question->id] ?? $sequence['answers'][$question->id] ?? null;
                if (is_string($answer) && $answer !== '' && $question->isCorrectAnswer($answer)) {
                    $currentCorrectStreak++;
                    $longestCorrectStreak = max($longestCorrectStreak, $currentCorrectStreak);
                } else {
                    $currentCorrectStreak = 0;
                }
            }
        }
        $nodeBalance = max(0, (int) $student->node_balance);
        $practiceLevel = intdiv($nodeBalance, 200) + 1;
        $levelName = match (true) {
            $practiceLevel === 1 => 'Getting started',
            $practiceLevel === 2 => 'Apprentice',
            $practiceLevel === 3 => 'Problem solver',
            default => 'Logic builder',
        };
        $bestScore = $bestAttempt['score'] ?? null;
        $milestones = collect([
            [
                'name' => 'First quiz',
                'progress' => min(1, $attempts->count()),
                'target' => 1,
                'complete' => $attempts->isNotEmpty(),
                'requirement' => 'Complete one quiz',
            ],
            [
                'name' => '3-day streak',
                'progress' => min(3, max(0, (int) $student->quiz_streak)),
                'target' => 3,
                'complete' => (int) $student->quiz_streak >= 3,
                'requirement' => 'Practice on 3 consecutive days',
            ],
            [
                'name' => '80% score',
                'progress' => min(80, (float) ($bestScore ?? 0)),
                'target' => 80,
                'complete' => $bestScore !== null && $bestScore >= 80,
                'requirement' => 'Score at least 80% on a quiz',
            ],
            [
                'name' => '10 correct in a row',
                'progress' => min(10, $longestCorrectStreak),
                'target' => 10,
                'complete' => $longestCorrectStreak >= 10,
                'requirement' => 'Answer 10 quiz questions correctly in sequence',
            ],
        ]);
        $scoreDelta = $currentWeekAttempts->isNotEmpty() && $previousWeekAttempts->isNotEmpty()
            ? round($currentWeekAttempts->avg('score') - $previousWeekAttempts->avg('score'), 1)
            : null;

        return [
            'mastery' => $mastery,
            'missed_topics' => $missedTopics,
            'attempts' => $attempts->sortByDesc('taken_at')->take(12)->sortBy('taken_at')->values(),
            'total_attempts' => $attempts->count(),
            'latest_attempt' => $attempts->last(),
            'best_topic_attempt' => $bestTopicAttempt,
            'growth_label' => match (true) {
                $attempts->isEmpty() => 'Just getting started',
                $overallAccuracy >= 85 => 'Strong understanding',
                $overallAccuracy >= 70 => 'Finding a rhythm',
                $overallAccuracy >= 50 => 'Building momentum',
                default => 'Learning the foundations',
            },
            'node_progress' => [
                'balance' => $nodeBalance,
                'level' => $practiceLevel,
                'level_name' => $levelName,
                'current' => $nodeBalance % 200,
                'target' => 200,
                'remaining' => 200 - ($nodeBalance % 200),
                'base_quizzes_to_next' => (int) ceil((200 - ($nodeBalance % 200)) / 50),
            ],
            'weekly_comparison' => [
                'current_quizzes' => $currentWeekAttempts->count(),
                'previous_quizzes' => $previousWeekAttempts->count(),
                'quiz_delta' => $currentWeekAttempts->count() - $previousWeekAttempts->count(),
                'current_average' => $currentWeekAttempts->isEmpty() ? null : round($currentWeekAttempts->avg('score'), 1),
                'previous_average' => $previousWeekAttempts->isEmpty() ? null : round($previousWeekAttempts->avg('score'), 1),
                'score_delta' => $scoreDelta,
            ],
            'personal_best' => $bestAttempt,
            'activity_heatmap' => $activityHeatmap,
            'milestones' => $milestones,
            'longest_correct_streak' => $longestCorrectStreak,
            'estimated_quiz_minutes' => $answerResponseTimes->count() >= 5 && $medianResponseSeconds !== null
                ? max(1, (int) round(($medianResponseSeconds * 10) / 60))
                : null,
            'self_study_completion' => [
                'started' => $selfStudyStartedCount,
                'completed' => $selfStudy->count(),
                'rate' => $selfStudyStartedCount > 0
                    ? round(($selfStudy->count() / $selfStudyStartedCount) * 100, 1)
                    : null,
                'label' => 'completed attempts / started attempts',
            ],
            'challenge_runs' => $challengeEvents->count(),
            'challenge_pass_rate' => $challengeEvents->isEmpty()
                ? null
                : round(($challengeEvents->filter(fn (AnalyticsEvent $event) => data_get($event->payload, 'passed') === true)->count() / $challengeEvents->count()) * 100, 1),
            'challenge_difficulty' => $challengeDifficulty,
            'quiz_difficulty_scores' => $quizDifficultyScores,
            'challenge_concepts' => $challengeConcepts,
            'challenge_failures' => $failures,
            'weakest_topic' => $weakestTopic,
            'knowledge_level' => $overallAccuracy === null
                ? null
                : KnowledgeLevel::forAccuracy($overallAccuracy),
            'overall_accuracy' => $overallAccuracy,
        ];
    }

    private function missedTopics(Collection $selfStudy, Collection $liveParticipants): Collection
    {
        $groups = [];
        $addMissedQuestion = function (
            $question,
            string $language,
            string $fallbackTopic,
            string $attemptKey,
        ) use (&$groups): void {
            $questionTopic = $question->getAttribute('topic');
            $topic = is_string($questionTopic) && trim($questionTopic) !== ''
                ? trim($questionTopic)
                : $fallbackTopic;
            $key = mb_strtolower($language.'|'.$topic, 'UTF-8');

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'language' => $language,
                    'topic' => $topic,
                    'missed_questions' => 0,
                    'attempts' => [],
                    'examples' => [],
                ];
            }

            $groups[$key]['attempts'][$attemptKey] = true;
            $groups[$key]['missed_questions']++;
            $questionId = (string) $question->id;
            if (! isset($groups[$key]['examples'][$questionId]) && count($groups[$key]['examples']) < 2) {
                $groups[$key]['examples'][$questionId] = [
                    'question' => trim(strip_tags((string) $question->question_text)),
                    'explanation' => trim((string) $question->explanation),
                ];
            }
        };

        foreach ($selfStudy as $session) {
            $answers = $session->answers ?? [];
            foreach ($session->questions as $question) {
                $answer = $answers[(string) $question->id] ?? $answers[$question->id] ?? null;
                if (! is_string($answer) || ! $question->isCorrectAnswer($answer)) {
                    $addMissedQuestion(
                        $question,
                        $session->language ?? 'Other',
                        $session->topic ?? 'Other',
                        'self-study:'.$session->id,
                    );
                }
            }
        }

        foreach ($liveParticipants as $participant) {
            $quiz = $participant->quizSession?->quiz;
            $questions = $quiz?->questions ?? collect();
            $answers = $participant->answers ?? [];
            foreach ($questions as $question) {
                $answer = $answers[(string) $question->id] ?? $answers[$question->id] ?? null;
                if (! is_string($answer) || ! $question->isCorrectAnswer($answer)) {
                    $addMissedQuestion(
                        $question,
                        $quiz?->language ?? 'General / Multi-Language',
                        $quiz?->title ?? 'Live assessment',
                        'live:'.$participant->id,
                    );
                }
            }
        }

        return collect($groups)
            ->map(fn (array $group) => [
                ...$group,
                'attempts' => count($group['attempts']),
                'examples' => array_values($group['examples']),
            ])
            ->sortByDesc('missed_questions')
            ->take(5)
            ->values();
    }

    public function studentWidget(User $student): array
    {
        $progress = $this->studentProgress($student);
        $today = now()->startOfDay();
        $activitySince = $today->copy()->subDays(6);
        $selfStudyDates = QuizSession::query()
            ->where('student_id', $student->id)
            ->where('type', 'self_study')
            ->where('status', 'completed')
            ->where('updated_at', '>=', $activitySince)
            ->selectRaw('DATE(updated_at) as practice_date')
            ->distinct()
            ->pluck('practice_date');
        $liveDates = SessionParticipant::query()
            ->where('student_id', $student->id)
            ->where('status', 'completed')
            ->where('updated_at', '>=', $activitySince)
            ->selectRaw('DATE(updated_at) as practice_date')
            ->distinct()
            ->pluck('practice_date');
        $practiceDates = $selfStudyDates
            ->merge($liveDates)
            ->map(fn ($date) => (string) $date)
            ->unique()
            ->values();
        $weeklyActivity = collect(range(6, 0))
            ->map(function (int $daysAgo) use ($practiceDates): array {
                $date = today()->subDays($daysAgo);

                return [
                    'date' => $date->toDateString(),
                    'label' => $date->format('D'),
                    'completed' => $practiceDates->contains($date->toDateString()),
                    'is_today' => $daysAgo === 0,
                ];
            })
            ->all();
        $completedToday = QuizSession::query()
            ->where('student_id', $student->id)
            ->where('type', 'self_study')
            ->where('status', 'completed')
            ->whereDate('updated_at', today())
            ->count()
            + SessionParticipant::query()
                ->where('student_id', $student->id)
                ->where('status', 'completed')
                ->whereDate('updated_at', today())
                ->count();
        $todayEvents = AnalyticsEvent::query()
            ->where('user_id', $student->id)
            ->where('occurred_at', '>=', $today)
            ->get(['event_type', 'language', 'payload']);
        $phpAnswersToday = $todayEvents
            ->where('event_type', 'answer_submitted')
            ->filter(fn (AnalyticsEvent $event) => $event->language === 'PHP')
            ->count();
        $strongScoresToday = $todayEvents
            ->where('event_type', 'attempt_completed')
            ->filter(function (AnalyticsEvent $event): bool {
                $questionCount = (int) data_get($event->payload, 'question_count', 0);

                return $questionCount > 0
                    && ((int) data_get($event->payload, 'score', 0) / $questionCount) >= 0.8;
            })
            ->count();
        $challengeRunsToday = $todayEvents->where('event_type', 'challenge_run')->count();

        return [
            'attempt_count' => $progress['total_attempts'],
            'weakest_topic' => $progress['weakest_topic'],
            'mastery' => $progress['mastery']->sortBy([
                ['language', 'asc'],
                ['topic', 'asc'],
            ])->take(12)->values(),
            'knowledge_level' => $progress['knowledge_level'],
            'recent_attempts' => $progress['attempts']
                ->sortByDesc('taken_at')
                ->take(3)
                ->values(),
            'completed_today' => $completedToday,
            'weekly_activity' => $weeklyActivity,
            'daily_quests' => [
                'php_questions' => min(10, $phpAnswersToday),
                'strong_score' => min(1, $strongScoresToday),
                'challenge_runs' => min(1, $challengeRunsToday),
            ],
        ];
    }

    private function managedStudentIds(User $professor, ?Classroom $classroom = null): array
    {
        if ($classroom) {
            return $classroom->students()->where('users.role', 'student')->pluck('users.id')->all();
        }

        $classroomIds = $professor->classrooms()->pluck('id');
        $classroomStudentIds = DB::table('classroom_student')
            ->whereIn('classroom_id', $classroomIds)
            ->pluck('student_id');
        $whitelistedEmails = WhitelistedStudent::query()
            ->where('professor_id', $professor->id)
            ->where('status', 'active')
            ->pluck('email');
        $whitelistedStudentIds = User::query()
            ->whereIn('personal_email', $whitelistedEmails)
            ->where('role', 'student')
            ->pluck('id');
        $createdStudentIds = User::query()
            ->where('created_by_user_id', $professor->id)
            ->where('role', 'student')
            ->pluck('id');

        $classroomStudentIds = User::query()
            ->whereIn('id', $classroomStudentIds)
            ->where('role', 'student')
            ->pluck('id');

        return $classroomStudentIds
            ->merge($whitelistedStudentIds)
            ->merge($createdStudentIds)
            ->unique()
            ->values()
            ->all();
    }

    private function topicMastery(array $studentIds, array $filters): Collection
    {
        $query = QuizSession::query()
            ->whereIn('student_id', $studentIds)
            ->where('type', 'self_study')
            ->where('status', 'completed')
            ->withCount('questions')
            ->orderBy('language')
            ->orderBy('topic');
        if (! empty($filters['date_from'])) {
            $query->whereDate('updated_at', '>=', $filters['date_from']);
        }
        if (! empty($filters['date_to'])) {
            $query->whereDate('updated_at', '<=', $filters['date_to']);
        }

        return $query->get()
            ->groupBy(fn (QuizSession $session) => $session->language.'|'.$session->topic)
            ->map(function (Collection $group) {
                $studentCount = $group->pluck('student_id')->unique()->count();
                $suppressed = $studentCount < self::MIN_COHORT_SIZE;
                $studentScores = $group->groupBy('student_id')->map(
                    fn (Collection $attempts) => $attempts->avg(fn (QuizSession $session) => $this->scorePercent($session, $session->questions_count))
                );

                return [
                    'language' => $group->first()->language,
                    'topic' => $group->first()->topic,
                    'student_count' => $studentCount,
                    'accuracy' => $suppressed ? null : round($studentScores->avg(), 1),
                    'suppressed' => $suppressed,
                ];
            })->values();
    }

    private function scoreDistribution(Collection $scores): array
    {
        $buckets = [
            '0–49%' => [0, 50],
            '50–69%' => [50, 70],
            '70–84%' => [70, 85],
            '85–100%' => [85, 101],
        ];

        return collect($buckets)->map(fn (array $range) => $scores
            ->filter(fn ($score) => $score >= $range[0] && $score < $range[1])
            ->count())->all();
    }

    private function scorePercent(?object $attempt, int $questionCount): float
    {
        return ! $attempt || $questionCount < 1 ? 0 : round(((int) $attempt->score / $questionCount) * 100, 1);
    }

    private function median(Collection $values): ?float
    {
        $sorted = $values->filter(fn ($value) => is_numeric($value))->map(fn ($value) => (float) $value)->sort()->values();
        $count = $sorted->count();
        if ($count === 0) {
            return null;
        }

        $middle = intdiv($count, 2);

        return round($count % 2
            ? $sorted[$middle]
            : ($sorted[$middle - 1] + $sorted[$middle]) / 2, 1);
    }
}
