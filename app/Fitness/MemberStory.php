<?php

declare(strict_types=1);

namespace App\Fitness;

use App\Coach\LiftBook;
use App\Fitness\Measures\OneRepMax;
use App\Models\User;
use App\Services\Exercises\ExerciseAliases;

/**
 * What one member's card says under it, in plain numbers: its best measure,
 * what the next level takes, and the next step from the lift book.
 */
final readonly class MemberStory
{
    private const int LEVELS_PER_STANDARD = 10;

    private const int EXAMPLE_REPS = 5;

    /**
     * @param  array{member: string, level: int, best: array<string, float|int|string|null>|null}  $row  from Crew
     * @return list<string>
     */
    public static function lines(User $user, array $row): array
    {
        $member = Member::from($row['member']);
        $best = $row['best'];
        $next = ($row['level'] + 1) / self::LEVELS_PER_STANDARD;

        return array_values(array_filter([
            ...self::bestLines($member, $best),
            self::rungLine($member, $best, $row['level'] + 1, $next),
            self::stepLine($user, $best),
        ]));
    }

    /**
     * @param  array<string, float|int|string|null>|null  $best
     * @return list<string>
     */
    private static function bestLines(Member $member, ?array $best): array
    {
        if ($best === null) {
            return ['No measure yet: log '.self::howToMeasure($member).'.'];
        }

        return match ($member) {
            Member::Run => [sprintf('Best: %d of %d cardio minutes in a week', $best['cardio_minutes_7d'], $best['guideline_minutes'])],
            Member::Hold => [sprintf('Best: a %d second hold', (int) $best['longest_hold_seconds'])],
            default => [
                sprintf('Best: %s, about %s kg for one rep', $best['exercise'], $best['e1rm_kg']),
                sprintf('That is %s x body weight; the standard is %s x', $best['e1rm_per_body_weight'], $best['standard']),
            ],
        };
    }

    /** @param  array<string, float|int|string|null>|null  $best */
    private static function rungLine(Member $member, ?array $best, int $level, float $share): ?string
    {
        return match (true) {
            $member === Member::Run => sprintf('Level %d at %d cardio minutes in a week', $level, (int) ceil($share * (float) config('fitness.power.cardio_minutes_guideline'))),
            $member === Member::Hold => sprintf('Level %d at a %d second hold', $level, (int) ceil($share * (float) config('fitness.power.core_hold_standard_seconds'))),
            $best === null => null,
            default => self::liftRung($level, $share, $best),
        };
    }

    /** @param  array<string, float|int|string|null>  $best */
    private static function liftRung(int $level, float $share, array $best): string
    {
        $oneRep = $share * (float) $best['standard'] * (float) $best['body_weight_kg'];
        $example = $oneRep / OneRepMax::epley(1.0, self::EXAMPLE_REPS);

        return sprintf('Level %d at about %s kg for one rep, for example %d reps at %s kg', $level, self::kg($oneRep), self::EXAMPLE_REPS, self::kg(ceil($example / 2.5) * 2.5));
    }

    /** @param  array<string, float|int|string|null>|null  $best */
    private static function stepLine(User $user, ?array $best): ?string
    {
        $lift = $best['exercise'] ?? null;

        if ($lift === null) {
            return null;
        }

        $row = collect(LiftBook::for($user))->first(static fn (array $r): bool => ExerciseAliases::key($r['lift']) === ExerciseAliases::key((string) $lift));

        return $row === null ? null : sprintf('Next step from your log: %s %s', $row['lift'], $row['next']);
    }

    private static function howToMeasure(Member $member): string
    {
        return match ($member) {
            Member::Squat => 'a squat with its sets and kg',
            Member::Hinge => 'a deadlift with its sets and kg',
            Member::Push => 'a bench or overhead press with its sets and kg',
            Member::Pull => 'a barbell row with its sets and kg',
            Member::Run => 'a run or other cardio with its minutes',
            Member::Hold => 'a plank with its seconds',
        };
    }

    private static function kg(float $kg): string
    {
        return rtrim(rtrim(number_format($kg, 1, '.', ''), '0'), '.');
    }
}
