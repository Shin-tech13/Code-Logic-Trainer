<?php

namespace App\Services;

use App\Models\User;
use App\Models\QuizSession;
use App\Models\SessionParticipant;
use Illuminate\Support\Facades\DB;

class QuizRewardService
{
    /**
     * @return array{node_awarded: int, total_node: int, node_bonus: int, streak: int, badges: array<int, string>}
     */
    public function award(User $student, int $score, int $total, int $nodeBonus = 0): array
    {
        return DB::transaction(function () use ($student, $score, $total, $nodeBonus): array {
            $lockedStudent = User::query()->lockForUpdate()->findOrFail($student->id);
            $today = today();
            $lastCompleted = $lockedStudent->last_quiz_completed_on;

            $streak = match (true) {
                $lastCompleted?->isSameDay($today) => max(1, (int) $lockedStudent->quiz_streak),
                $lastCompleted?->isSameDay($today->copy()->subDay()) => (int) $lockedStudent->quiz_streak + 1,
                default => 1,
            };
            $accuracy = $total > 0 ? ($score / $total) * 100 : 0;
            $baseNode = 50 + ($accuracy >= 80 ? 25 : 0) + ($streak >= 3 ? 10 : 0);
            $nodeAwarded = $baseNode + $nodeBonus;
            $newTotal = (int) $lockedStudent->node_balance + $nodeAwarded;
            $badges = $lockedStudent->badges ?? [];
            $unlocked = [];
            $completedQuizCount = QuizSession::query()
                ->where('student_id', $lockedStudent->id)
                ->where('status', 'completed')
                ->count()
                + SessionParticipant::query()
                    ->where('student_id', $lockedStudent->id)
                    ->where('status', 'completed')
                    ->count();

            if ($completedQuizCount === 1 && ! in_array('First quiz', $badges, true)) {
                $unlocked[] = 'First quiz';
            }
            if ($newTotal >= 500 && ! in_array('500 NODE', $badges, true)) {
                $unlocked[] = '500 NODE';
            }
            if ($streak >= 7 && ! in_array('7-day streak', $badges, true)) {
                $unlocked[] = '7-day streak';
            }

            $lockedStudent->forceFill([
                'node_balance' => $newTotal,
                'quiz_streak' => $streak,
                'last_quiz_completed_on' => $today,
                'badges' => array_values(array_unique([...$badges, ...$unlocked])),
            ])->save();

            return [
                'node_awarded' => $nodeAwarded,
                'total_node' => $newTotal,
                'node_bonus' => $nodeBonus,
                'streak' => $streak,
                'badges' => $unlocked,
            ];
        });
    }
}
