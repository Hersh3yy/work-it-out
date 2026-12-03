<?php

declare(strict_types=1);

namespace App\Fitness;

use App\Models\ExerciseEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The roster in plain numbers. Power is what the member can do now (its
 * measure over the recent window, 1.0 at the standard); Level is the
 * highest power it ever reached, in tenths of the standard, so it only goes
 * up and a break costs power, never level (game direction, decision 2).
 * HP is today: the lowest readiness of the body parts its signature
 * exercise loads. Every number is computed; nothing here asks a model.
 */
final readonly class Crew
{
    private const int LEVELS_PER_STANDARD = 10;

    /** How far back the high-water mark looks, so the sweep stays cheap. */
    private const int LEVEL_DAYS = 365;

    /**
     * @return list<array{member: string, label: string, energy: string, level: int, power: float|null, hp: int, last_trained_on: string|null, best: array<string, float|int|string|null>|null}>
     */
    public static function for(User $user, ?CarbonInterface $on = null): array
    {
        $today = TrainingHistory::for($user, $on);
        $parts = BodyPartReadiness::from($today);
        $pastDays = self::trainedDays($user, $today->on);

        return array_map(static function (Member $member) use ($user, $today, $parts, $pastDays): array {
            $now = $member->power()->measure($today);
            $best = self::bestEver($user, $member, $pastDays, $now);

            return [
                'member' => $member->value,
                'label' => $member->label(),
                'energy' => $member->energy()->value,
                'level' => $best === null ? 0 : (int) floor($best->value * self::LEVELS_PER_STANDARD),
                'power' => $now?->value,
                'hp' => self::hp($member, $parts),
                'last_trained_on' => self::lastTrained($today, $member),
                'best' => $best?->measures,
            ];
        }, Member::cases());
    }

    /**
     * Every day in the last year something was logged, each the end of a window the power was measured on.
     *
     * @return list<CarbonImmutable>
     */
    private static function trainedDays(User $user, CarbonImmutable $until): array
    {
        return $user->workoutSessions()
            ->where('logged_at', '<', $until->startOfDay())
            ->where('logged_at', '>=', $until->subDays(self::LEVEL_DAYS))
            ->pluck('logged_at')
            ->map(static fn (CarbonInterface $at): string => $at->toDateString())
            ->unique()
            ->map(static fn (string $day): CarbonImmutable => CarbonImmutable::parse($day))
            ->values()
            ->all();
    }

    /** @param  list<CarbonImmutable>  $pastDays */
    private static function bestEver(User $user, Member $member, array $pastDays, ?PowerReading $now): ?PowerReading
    {
        $best = $now;

        foreach ($pastDays as $day) {
            $then = $member->power()->measure(TrainingHistory::for($user, $day));
            $best = $then !== null && ($best === null || $then->value > $best->value) ? $then : $best;
        }

        return $best;
    }

    private static function hp(Member $member, BodyPartReadiness $parts): int
    {
        $areas = ExerciseCatalogue::areasFor($member->signatureExercise());

        return $areas === [] ? (int) config('fitness.readiness.full') : min(array_map($parts->of(...), $areas));
    }

    private static function lastTrained(TrainingHistory $history, Member $member): ?string
    {
        $days = $history->within((int) config('fitness.history_days'))
            ->filter(static fn (ExerciseEntry $entry): bool => ExerciseCatalogue::hasPattern($entry->exercise_name, $member->pattern()))
            ->map($history->daysAgo(...));

        return $days->isEmpty() ? null : $history->on->subDays((int) $days->min())->toDateString();
    }
}
