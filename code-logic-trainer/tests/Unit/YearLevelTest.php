<?php

use App\Support\YearLevel;

test('year levels normalize accepted numeric and label variants', function (string $input, string $expected) {
    expect(YearLevel::normalize($input))->toBe($expected);
})->with([
    'digit one' => ['1', '1st Year'],
    'ordinal one' => ['1st', '1st Year'],
    'uppercase one' => ['1ST YEAR', '1st Year'],
    'year before number' => ['year 1', '1st Year'],
    'extra spaces' => ['  1st   year ', '1st Year'],
    'hyphenated one' => ['1st-year', '1st Year'],
    'digit two' => ['2', '2nd Year'],
    'ordinal two' => ['2nd', '2nd Year'],
    'uppercase three' => ['3RD', '3rd Year'],
    'digit four' => ['4', '4th Year'],
    'ordinal five' => ['5th year', '5th Year'],
    'repeated same number' => ['1st 1 year', '1st Year'],
]);

test('year level ordinal suffixes handle teen exceptions', function (int $number, string $expected) {
    expect(YearLevel::suffixFor($number))->toBe($expected);
})->with([
    'one' => [1, 'st'],
    'two' => [2, 'nd'],
    'three' => [3, 'rd'],
    'four' => [4, 'th'],
    'eleven' => [11, 'th'],
    'twelve' => [12, 'th'],
    'thirteen' => [13, 'th'],
    'twenty one' => [21, 'st'],
    'twenty two' => [22, 'nd'],
    'twenty three' => [23, 'rd'],
]);

test('year level normalization rejects invalid and ambiguous values', function (mixed $input) {
    expect(YearLevel::normalize($input))->toBeNull();
})->with([
    'zero' => ['0'],
    'six' => ['6'],
    'ninety nine' => ['99'],
    'no number' => ['freshman'],
    'empty' => [''],
    'different numbers' => ['1st 2nd year'],
    'overlong input' => [str_repeat('1', 31)],
    'non ASCII digit' => ["\u{0661}"],
]);
