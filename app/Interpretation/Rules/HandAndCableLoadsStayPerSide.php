<?php

declare(strict_types=1);

namespace App\Interpretation\Rules;

use App\Interpretation\ExerciseNotes;
use App\Services\Exercises\ExerciseLine;

/**
 * "12 kg per side" on a cable fly is one stack of 12, the way a dumbbell
 * load is per hand: only plates on a bar add up. Runs before
 * PlatesPerSideMakeTheLoad, which then has nothing left to double.
 */
final class HandAndCableLoadsStayPerSide implements InterpretationRule
{
    private const string LOADED_PER_HAND_OR_STACK = '/\b(?:cables?|crossovers?|fly|flyes?|flies|dumbbells?|db|kettlebells?|kb)\b/i';

    public function apply(string $text, array $parsed): RuleResult
    {
        foreach ($parsed['exercises'] ?? [] as $index => $exercise) {
            $perSide = $exercise['per_side_kg'] ?? null;

            if (! is_numeric($perSide) || ! preg_match(self::LOADED_PER_HAND_OR_STACK, (string) ($exercise['exercise_name'] ?? ''))) {
                continue;
            }

            $exercise['weight_kg'] ??= round((float) $perSide, 2);
            $exercise['per_side_kg'] = null;
            $parsed['exercises'][$index] = ExerciseNotes::add($exercise, ExerciseLine::number($perSide).' kg per side');
        }

        return RuleResult::continue($parsed);
    }
}
