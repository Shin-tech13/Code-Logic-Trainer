<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

final class DartScoring
{
    public static function fromCoordinates(mixed $x, mixed $y): int
    {
        if (! is_numeric($x) || ! is_numeric($y)) {
            throw ValidationException::withMessages([
                'dart_throws' => 'Each dart throw needs valid board coordinates.',
            ]);
        }

        $x = (float) $x;
        $y = (float) $y;
        if ($x < 0 || $x > 1 || $y < 0 || $y > 1) {
            throw ValidationException::withMessages([
                'dart_throws' => 'Dart coordinates must stay within the board.',
            ]);
        }

        $distance = sqrt((($x - 0.5) ** 2) + (($y - 0.5) ** 2));

        return match (true) {
            $distance <= 0.075 => 50,
            $distance <= 0.18 => 25,
            $distance <= 0.34 => 10,
            default => 0,
        };
    }

    public static function selectorPoints(int $optionIndex): int
    {
        return match ($optionIndex) {
            0 => 50,
            1 => 25,
            2 => 10,
            default => 0,
        };
    }
}
