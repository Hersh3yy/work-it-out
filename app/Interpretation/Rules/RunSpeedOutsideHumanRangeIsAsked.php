<?php

declare(strict_types=1);

namespace App\Interpretation\Rules;

use App\Services\Exercises\ExerciseLine;

/**
 * A run or walk slower than 1 km/h or faster than 25 km/h is a misread time,
 * not a feat: the time is not saved and the person is asked for it, before
 * any other question.
 */
final class RunSpeedOutsideHumanRangeIsAsked implements InterpretationRule
{
    private const float SLOWEST_KMH = 1.0;

    private const float FASTEST_KMH = 25.0;

    private const string RUN_OR_WALK = '/\b(?:run|runs|running|jog|jogging|walk|walking|treadmill|hardlopen|wandelen)\b/i';

    public function apply(string $text, array $parsed): RuleResult
    {
        foreach ($parsed['exercises'] ?? [] as $index => $exercise) {
            if (! self::isAMisreadRun($exercise)) {
                continue;
            }

            $parsed['exercises'][$index]['duration_seconds'] = null;
            $parsed['questions'] = [self::timeQuestion($index, $exercise), ...($parsed['questions'] ?? [])];

            return RuleResult::continue($parsed);
        }

        return RuleResult::continue($parsed);
    }

    /**
     * @param  array<string, mixed>  $exercise
     */
    private static function isAMisreadRun(array $exercise): bool
    {
        if (! self::isOneRunOrWalkWithTimeAndDistance($exercise)) {
            return false;
        }

        $kmh = ($exercise['distance_meters'] / 1000) / ($exercise['duration_seconds'] / 3600);

        return $kmh < self::SLOWEST_KMH || $kmh > self::FASTEST_KMH;
    }

    /**
     * @param  array<string, mixed>  $exercise
     */
    private static function isOneRunOrWalkWithTimeAndDistance(array $exercise): bool
    {
        return is_numeric($exercise['duration_seconds'] ?? null) && $exercise['duration_seconds'] > 0
            && is_numeric($exercise['distance_meters'] ?? null) && $exercise['distance_meters'] > 0
            && ($exercise['set_list'] ?? []) === []
            && (int) ($exercise['sets'] ?? 1) <= 1
            && preg_match(self::RUN_OR_WALK, (string) ($exercise['exercise_name'] ?? '')) === 1;
    }

    /**
     * @param  array<string, mixed>  $exercise
     * @return array{field: string, question: string}
     */
    private static function timeQuestion(int $index, array $exercise): array
    {
        return [
            'field' => "exercises.{$index}.duration_seconds",
            'question' => sprintf(
                'How long did the %s km %s take?',
                ExerciseLine::number((float) $exercise['distance_meters'] / 1000),
                mb_strtolower((string) $exercise['exercise_name']),
            ),
        ];
    }
}
