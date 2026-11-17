<?php

declare(strict_types=1);

namespace App\Coach;

use App\Fitness\Exercise;
use App\Fitness\ExerciseCatalogue;
use App\Services\Exercises\ExerciseAliases;

/**
 * Whether a session the coach wrote was then trained, in plain code: the
 * numbered exercises of the plan against the exercises logged after it.
 * "yes" when every one was logged, "partly" when some were, "no" when none
 * was; null when the answer holds no numbered session (a rest day, a tip).
 * The coach reads it instead of guessing, so a plan that did not happen is
 * never sent again unchanged.
 */
final class LoggedAfterwards
{
    public const string YES = 'yes';

    public const string NO = 'no';

    public const string PARTLY = 'partly';

    /** "2. Chest-supported row 4x10 at 25 kg (...)": the exercise is what comes before the first number. */
    private const string PLAN_LINE = '/^\s*\d+[.)]\s*([^\d(:]+?)\s*(?:\d|\(|:|$)/mu';

    private const string NOT_AN_EXERCISE = '/^(warm[\s-]?up|cool[\s-]?down|cardio|rest|finish|then)\b/iu';

    /**
     * @param  iterable<string>  $loggedNames  exercises logged after the plan
     */
    public static function verdict(string $plan, iterable $loggedNames): ?string
    {
        $planned = self::plannedExercises($plan);

        if ($planned === []) {
            return null;
        }

        $logged = is_array($loggedNames) ? $loggedNames : iterator_to_array($loggedNames, false);
        $done = array_filter($planned, static fn (string $exercise): bool => array_any($logged, static fn (string $name): bool => self::same($exercise, $name)));

        return match (count($done)) {
            0 => self::NO,
            count($planned) => self::YES,
            default => self::PARTLY,
        };
    }

    /**
     * @return list<string>
     */
    private static function plannedExercises(string $plan): array
    {
        preg_match_all(self::PLAN_LINE, $plan, $matches);

        return array_values(array_filter(
            array_map(static fn (string $name): string => trim($name, " \t.,;-"), $matches[1]),
            static fn (string $name): bool => $name !== '' && ! preg_match(self::NOT_AN_EXERCISE, $name),
        ));
    }

    /** The same lift by key ("dumbbell row" holds "row") or by catalogue entry. */
    private static function same(string $planned, string $logged): bool
    {
        $a = ExerciseAliases::key($planned);
        $b = ExerciseAliases::key($logged);

        if ($a === $b || str_contains($a, $b) || str_contains($b, $a)) {
            return true;
        }

        $names = static fn (string $written): array => array_map(static fn (Exercise $e): string => $e->name, ExerciseCatalogue::matching($written));

        return array_intersect($names($planned), $names($logged)) !== [];
    }
}
