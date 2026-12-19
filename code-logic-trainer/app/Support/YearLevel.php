<?php

namespace App\Support;

final class YearLevel
{
    public const VALIDATION_MESSAGE = 'Please enter a year level from 1 to 5.';

    private const VALID_NUMBERS = ['1', '2', '3', '4', '5'];

    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > 30) {
            return null;
        }

        $text = trim(preg_replace('/^\s+|\s+$/u', '', $value) ?? $value);
        if ($text === '') {
            return null;
        }

        $nonAsciiDigits = preg_replace('/[0-9]/', '', $text);
        if (preg_match('/\p{N}/u', $nonAsciiDigits ?? '') === 1) {
            return null;
        }

        preg_match_all('/[0-9]+/', $text, $matches);
        if ($matches[0] === []) {
            return null;
        }

        $numbers = array_values(array_unique(array_map(
            static fn (string $digits): string => ltrim($digits, '0') ?: '0',
            $matches[0]
        )));

        if (count($numbers) !== 1 || ! in_array($numbers[0], self::VALID_NUMBERS, true)) {
            return null;
        }

        $number = (int) $numbers[0];

        return $number.self::suffixFor($number).' Year';
    }

    /** @return list<string> */
    public static function options(): array
    {
        return array_map(
            static fn (int $number): string => $number.self::suffixFor($number).' Year',
            range(1, 5)
        );
    }

    public static function suffixFor(int $number): string
    {
        if (in_array($number % 100, [11, 12, 13], true)) {
            return 'th';
        }

        return match ($number % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };
    }
}
