<?php

declare(strict_types=1);

namespace App\Interpretation\Rules;

use App\Models\ExerciseSet;
use App\Services\Exercises\ExerciseAliases;

/**
 * A warm-up set then the work sets, or one accessory at two loads, can come
 * back from the reader as the same lift twice in a row. Two entries split the
 * lift's volume and record, so the blocks become one exercise with every set
 * listed, and the questions point at the joined exercise. Runs after the unit
 * rules, so each block's load is already in kg.
 */
final class SameLiftInARowIsOneEntry implements InterpretationRule
{
    private const int MAX_SETS = 50;

    public function apply(string $text, array $parsed): RuleResult
    {
        $joined = [];
        $moves = [];

        foreach (array_values($parsed['exercises'] ?? []) as $index => $exercise) {
            $last = array_key_last($joined);

            if ($last !== null && self::canJoin($joined[$last], $exercise)) {
                $moves[$index] = ['index' => $last, 'offset' => count(self::setsOf($joined[$last]))];
                $joined[$last] = self::join($joined[$last], $exercise);

                continue;
            }

            $moves[$index] = ['index' => count($joined), 'offset' => 0];
            $joined[] = $exercise;
        }

        if (count($joined) === count($parsed['exercises'] ?? [])) {
            return RuleResult::continue($parsed);
        }

        $parsed['exercises'] = $joined;
        $parsed['questions'] = array_map(
            static fn (array $question): array => self::pointedAtTheJoinedLift($question, $moves),
            $parsed['questions'] ?? [],
        );

        return RuleResult::continue($parsed);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $exercise
     */
    private static function canJoin(array $before, array $exercise): bool
    {
        return self::nameKey($before) === self::nameKey($exercise)
            && ($before['group'] ?? null) === ($exercise['group'] ?? null)
            && self::setsOf($before) !== []
            && self::setsOf($exercise) !== [];
    }

    /**
     * @param  array<string, mixed>  $exercise
     */
    private static function nameKey(array $exercise): string
    {
        return mb_strtolower(ExerciseAliases::canonical((string) ($exercise['exercise_name'] ?? '')));
    }

    /**
     * @param  array<string, mixed>  $first
     * @param  array<string, mixed>  $second
     * @return array<string, mixed>
     */
    private static function join(array $first, array $second): array
    {
        $sets = [...self::setsOf($first), ...self::setsOf($second)];

        foreach (ExerciseSet::VALUES as $value) {
            $first[$value] = self::sharedBy($sets, $value);
        }

        $notes = array_unique(array_filter([trim((string) ($first['notes'] ?? '')), trim((string) ($second['notes'] ?? ''))]));

        return [
            ...$first,
            'sets' => count($sets),
            'set_list' => $sets,
            'notes' => $notes === [] ? null : implode(', ', $notes),
        ];
    }

    /**
     * Every set of one block with its own values, the block's filling the gaps;
     * empty when the block does not say how many sets it had.
     *
     * @param  array<string, mixed>  $exercise
     * @return list<array<string, mixed>>
     */
    private static function setsOf(array $exercise): array
    {
        $own = self::valuesOf($exercise);
        $listed = is_array($exercise['set_list'] ?? null) ? array_values($exercise['set_list']) : [];

        if ($listed !== []) {
            return array_map(
                static fn (array $set): array => array_replace($own, array_filter(self::valuesOf($set), static fn ($value): bool => $value !== null)),
                array_slice($listed, 0, self::MAX_SETS),
            );
        }

        $count = $exercise['sets'] ?? null;

        return is_int($count) && $count >= 1 && $count <= self::MAX_SETS ? array_fill(0, $count, $own) : [];
    }

    /**
     * @param  array<string, mixed>  $set
     * @return array<string, mixed>
     */
    private static function valuesOf(array $set): array
    {
        return array_replace(array_fill_keys(ExerciseSet::VALUES, null), array_intersect_key($set, array_flip(ExerciseSet::VALUES)));
    }

    /**
     * @param  list<array<string, mixed>>  $sets
     */
    private static function sharedBy(array $sets, string $value): mixed
    {
        $values = array_unique(array_map(static fn (array $set): string => is_numeric($set[$value]) ? (string) (float) $set[$value] : 'none', $sets));

        return count($values) === 1 ? $sets[0][$value] : null;
    }

    /**
     * "exercises.2.reps" becomes "exercises.1.reps" once block 2 joined block 1,
     * and "exercises.2.set_list.0.weight_kg" moves past block 1's sets.
     *
     * @param  array<string, mixed>  $question
     * @param  array<int, array{index: int, offset: int}>  $moves
     * @return array<string, mixed>
     */
    private static function pointedAtTheJoinedLift(array $question, array $moves): array
    {
        $question['field'] = preg_replace_callback(
            '/^exercises\.(\d+)(?:\.set_list\.(\d+))?/',
            static function (array $m) use ($moves): string {
                $move = $moves[(int) $m[1]] ?? ['index' => (int) $m[1], 'offset' => 0];
                $set = isset($m[2]) ? '.set_list.'.((int) $m[2] + $move['offset']) : '';

                return "exercises.{$move['index']}{$set}";
            },
            (string) ($question['field'] ?? ''),
        );

        return $question;
    }
}
