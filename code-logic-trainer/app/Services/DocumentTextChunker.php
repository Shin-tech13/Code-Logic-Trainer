<?php

namespace App\Services;

class DocumentTextChunker
{
    /** @return array<int, string> */
    public function split(string $text, int $maxCharacters): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }

        $maxCharacters = max(1000, $maxCharacters);
        $chunks = [];

        while (mb_strlen($text) > $maxCharacters) {
            $splitAt = mb_strpos($text, "\n\n", (int) ($maxCharacters * 0.65));
            if ($splitAt === false || $splitAt > $maxCharacters) {
                $splitAt = mb_strpos($text, "\n", (int) ($maxCharacters * 0.65));
            }
            if ($splitAt === false || $splitAt > $maxCharacters) {
                $splitAt = $maxCharacters;
            }

            $chunk = trim(mb_substr($text, 0, $splitAt));
            if ($chunk !== '') {
                $chunks[] = $chunk;
            }

            $text = trim(mb_substr($text, $splitAt));
        }

        if ($text !== '') {
            $chunks[] = $text;
        }

        return $chunks;
    }
}
