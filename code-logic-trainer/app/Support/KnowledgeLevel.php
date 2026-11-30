<?php

namespace App\Support;

final class KnowledgeLevel
{
    public static function forAccuracy(float|int|null $accuracy): array
    {
        $accuracy = max(0, min(100, (float) ($accuracy ?? 0)));

        return match (true) {
            $accuracy < 50 => ['key' => 'needs_improvement', 'label' => 'Needs More Improvement'],
            $accuracy < 70 => ['key' => 'beginner', 'label' => 'Beginner'],
            $accuracy < 85 => ['key' => 'intermediate', 'label' => 'Intermediate'],
            default => ['key' => 'advanced', 'label' => 'Advanced'],
        };
    }
}
