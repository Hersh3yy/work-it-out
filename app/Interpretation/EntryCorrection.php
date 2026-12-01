<?php

declare(strict_types=1);

namespace App\Interpretation;

use App\Services\Exercises\ExerciseAliases;

/**
 * A message that restates a saved exercise with its time and distance, read
 * without AI: "the run was 5 minutes 3 seconds, 570 metres", "no, it took
 * 25:40 for 5k". It points back with "was" or "took", so "run 5k in 25 min"
 * stays a new log. Every number must be a time or a distance with its unit;
 * anything else in the message means it is not a correction.
 */
final readonly class EntryCorrection
{
    private const string OPENING = '/^(?:(?:no|nope|actually|sorry|correction|wait)\b[\s,.:;!-]*)?(?:(?:the|my)\s+)?(?<name>[a-z][a-z\'-]*(?:\s+[a-z][a-z\'-]*){0,2}?)\s+(?:was|took)\s+(?<values>.+)$/su';

    private const string BETWEEN_VALUES = '/\s*(?:,(?!\d)|[;&]|\band\b|\bin\b|\bfor\b|\bover\b)\s*|\s+(?=\d)/u';

    private const string CLOCK = '/^(\d{1,2}):([0-5]\d)(?::([0-5]\d))?(?:\s*(?:min|mins|minutes))?$/';

    private const string AMOUNT = '/^(\d+(?:[.,]\d+)?)\s*([a-z]+)$/';

    /** Words that point at the entry the question is about without naming it. */
    private const array POINTERS = ['it', 'that', 'this', 'time', 'distance'];

    private const array SECONDS_PER = [
        'h' => 3600, 'hr' => 3600, 'hrs' => 3600, 'hour' => 3600, 'hours' => 3600,
        'min' => 60, 'mins' => 60, 'minute' => 60, 'minutes' => 60,
        's' => 1, 'sec' => 1, 'secs' => 1, 'second' => 1, 'seconds' => 1,
    ];

    private const array METERS_PER = [
        'm' => 1, 'meter' => 1, 'meters' => 1, 'metre' => 1, 'metres' => 1,
        'k' => 1000, 'km' => 1000, 'kms' => 1000, 'kilometer' => 1000, 'kilometers' => 1000, 'kilometre' => 1000, 'kilometres' => 1000,
    ];

    private const int MAX_SECONDS = 86_400;

    private const int MAX_METERS = 300_000;

    /**
     * @param  array{duration_seconds?: int, distance_meters?: int}  $values
     */
    private function __construct(
        private ?string $name,
        public array $values,
    ) {}

    public static function from(string $text): ?self
    {
        if (! preg_match(self::OPENING, mb_strtolower(trim($text, " \t\n\r.!")), $m)) {
            return null;
        }

        $values = self::values($m['values']);
        $name = in_array($m['name'], self::POINTERS, true) ? null : $m['name'];

        return $values === null ? null : new self($name, $values);
    }

    /** True when the message names this exercise ("the run", "my running") or only points at it ("it was"). */
    public function isAbout(string $exerciseName): bool
    {
        if ($this->name === null) {
            return true;
        }

        $named = ExerciseAliases::key(ExerciseAliases::canonical($this->name));
        $saved = ExerciseAliases::key($exerciseName);

        return str_starts_with($saved, $named) || str_starts_with($named, $saved);
    }

    /**
     * The time adds up over its parts ("5 minutes 3 seconds"); a second
     * distance, a number without a unit or a value out of range is no correction.
     *
     * @return array{duration_seconds?: int, distance_meters?: int}|null
     */
    private static function values(string $text): ?array
    {
        $seconds = null;
        $meters = null;

        foreach (preg_split(self::BETWEEN_VALUES, $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
            $time = self::seconds($part);
            $distance = $time === null ? self::meters($part) : null;

            if (($time === null && $distance === null) || ($distance !== null && $meters !== null)) {
                return null;
            }

            $seconds = $time === null ? $seconds : (int) $seconds + $time;
            $meters ??= $distance;
        }

        if (! self::inRange($seconds, self::MAX_SECONDS) || ! self::inRange($meters, self::MAX_METERS)) {
            return null;
        }

        $values = array_filter(['duration_seconds' => $seconds, 'distance_meters' => $meters], static fn (?int $value): bool => $value !== null);

        return $values === [] ? null : $values;
    }

    private static function inRange(?int $value, int $max): bool
    {
        return $value === null || ($value >= 1 && $value <= $max);
    }

    /** "5:03", "1:02:30", "25 min", "3 seconds". */
    private static function seconds(string $part): ?int
    {
        if (preg_match(self::CLOCK, $part, $clock)) {
            return isset($clock[3]) ? (int) $clock[1] * 3600 + (int) $clock[2] * 60 + (int) $clock[3] : (int) $clock[1] * 60 + (int) $clock[2];
        }

        return preg_match(self::AMOUNT, $part, $amount) && isset(self::SECONDS_PER[$amount[2]])
            ? (int) round(self::number($amount[1]) * self::SECONDS_PER[$amount[2]])
            : null;
    }

    /** "570 metres", "5k", "2.5 km". A bare "m" is metres, never minutes. */
    private static function meters(string $part): ?int
    {
        return preg_match(self::AMOUNT, $part, $amount) && isset(self::METERS_PER[$amount[2]])
            ? (int) round(self::number($amount[1]) * self::METERS_PER[$amount[2]])
            : null;
    }

    private static function number(string $digits): float
    {
        return (float) str_replace(',', '.', $digits);
    }
}
