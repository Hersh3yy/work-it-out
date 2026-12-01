<?php

declare(strict_types=1);

namespace App\Interpretation;

/**
 * The times and distances a message writes with their units, in the order
 * written, read without AI. "5m 3sec" is 303 seconds because an m before
 * seconds is minutes; a bare "20m" could be minutes or metres and is left to
 * the reader. A message that names hours is not read at all, so "1h 5 min"
 * never becomes five minutes.
 */
final class WrittenTimesAndDistances
{
    private const string NAMES_HOURS = '/\d\s*h(?:ours?|rs?)?\b|\bhour|\buur\b/iu';

    private const string MINUTES_AND_SECONDS = '(\d+)\s*(?:m|mins?|minutes?)\s*(?:and\s*)?(\d+)\s*(?:s|secs?|seconds?)\b';

    private const string MINUTES = '(\d+)\s*(?:mins?|minutes?)\b(?!\s*(?:\/|per\b))';

    private const string CLOCK = '(?<![\d:.])(\d{1,2}):([0-5]\d)(?![\d:])(?!\s*(?:\/|per\b|a\b|am\b|pm\b))';

    private const string KILOMETRES = '(\d+(?:[.,]\d+)?)\s*(?:km|kms|k)\b';

    private const string METRES = '(\d+(?:[.,]\d+)?)\s*(?:meters?|metres?|mtrs?)\b|(\d{3,})\s*m\b(?!\s*\d+\s*(?:s|secs?|seconds?)\b)';

    /**
     * @return list<int> seconds
     */
    public static function times(string $text): array
    {
        if (preg_match(self::NAMES_HOURS, $text)) {
            return [];
        }

        preg_match_all('/'.self::MINUTES_AND_SECONDS.'|'.self::MINUTES.'|'.self::CLOCK.'/iu', $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        return array_map(static fn (array $m): int => match (true) {
            $m[1] !== null => (int) $m[1] * 60 + (int) $m[2],
            $m[3] !== null => (int) $m[3] * 60,
            default => (int) $m[4] * 60 + (int) $m[5],
        }, $matches);
    }

    /**
     * @return list<int> metres
     */
    public static function meters(string $text): array
    {
        preg_match_all('/'.self::KILOMETRES.'|'.self::METRES.'/iu', $text, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);

        return array_map(static fn (array $m): int => match (true) {
            $m[1] !== null => (int) round(self::number($m[1]) * 1000),
            default => (int) round(self::number($m[2] ?? $m[3] ?? '0')),
        }, $matches);
    }

    private static function number(string $written): float
    {
        return (float) str_replace(',', '.', $written);
    }
}
