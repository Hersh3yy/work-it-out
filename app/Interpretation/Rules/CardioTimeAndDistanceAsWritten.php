<?php

declare(strict_types=1);

namespace App\Interpretation\Rules;

use App\Interpretation\WrittenTimesAndDistances;

/**
 * "5m 3sec 0.57km" came back from the reader as 500 m in 3 minutes. When
 * the message writes as many times (or distances) with units as there are
 * whole cardio efforts, they are paired in order and the written numbers
 * win. Any other count is too unsure to pair and the reader's values stay.
 */
final class CardioTimeAndDistanceAsWritten implements InterpretationRule
{
    public function apply(string $text, array $parsed): RuleResult
    {
        $efforts = array_keys(array_filter($parsed['exercises'] ?? [], self::isWholeCardioEffort(...)));

        foreach (['duration_seconds' => WrittenTimesAndDistances::times($text), 'distance_meters' => WrittenTimesAndDistances::meters($text)] as $field => $written) {
            if ($written === [] || count($written) !== count($efforts)) {
                continue;
            }

            foreach ($efforts as $order => $index) {
                $parsed['exercises'][$index][$field] = $written[$order];
            }
        }

        return RuleResult::continue($parsed);
    }

    /**
     * One run, ride or row done as a whole: a time or a distance, no load,
     * no rounds and no listed sets.
     *
     * @param  array<string, mixed>  $exercise
     */
    private static function isWholeCardioEffort(array $exercise): bool
    {
        return (($exercise['duration_seconds'] ?? null) !== null || ($exercise['distance_meters'] ?? null) !== null)
            && ($exercise['weight_kg'] ?? null) === null
            && ! ($exercise['bodyweight'] ?? false)
            && ($exercise['set_list'] ?? []) === []
            && (int) ($exercise['sets'] ?? 1) <= 1;
    }
}
