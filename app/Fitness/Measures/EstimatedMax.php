<?php

declare(strict_types=1);

namespace App\Fitness\Measures;

use App\Models\ExerciseEntry;
use App\Models\ExerciseSet;
use App\Models\User;
use App\Services\Exercises\ExerciseAliases;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The estimated one-rep max (Epley) of a lift, from the sets he logged:
 * per entry, per day over a window, and whether a new entry beats every
 * earlier one. Sets above config fitness.power.epley_max_reps reps and
 * assisted lifts say nothing about a max. Always an estimate, never a
 * tested single, and worded so.
 */
final class EstimatedMax
{
    /** The best estimate any of the entry's sets implies, or null when it carries no load. */
    public static function ofEntry(ExerciseEntry $entry): ?float
    {
        if (! $entry->isLoaded() || $entry->assisted) {
            return null;
        }

        $sets = $entry->setRows->isNotEmpty()
            ? $entry->setRows->map(static fn (ExerciseSet $set): array => [(int) $set->reps, (float) $set->weight_kg])
            : collect([[(int) $entry->reps, (float) $entry->weight_kg]]);

        $best = $sets
            ->filter(static fn (array $set): bool => $set[0] >= 1 && $set[0] <= (int) config('fitness.power.epley_max_reps') && $set[1] > 0)
            ->map(static fn (array $set): float => OneRepMax::epley($set[1], $set[0]))
            ->max();

        return $best === null ? null : round((float) $best, 1);
    }

    /**
     * The best estimate per training day of one lift, oldest first.
     *
     * @return list<array{day: CarbonImmutable, kg: float}>
     */
    public static function curve(User $user, string $lift, int $days): array
    {
        return self::entriesOf($user, $lift)
            ->filter(static fn (ExerciseEntry $entry): bool => $entry->activityLog->logged_on->greaterThanOrEqualTo(CarbonImmutable::today()->subDays($days)))
            ->groupBy(static fn (ExerciseEntry $entry): string => $entry->activityLog->logged_on->toDateString())
            ->map(static fn (Collection $entries, string $day): array => ['day' => CarbonImmutable::parse($day), 'kg' => (float) $entries->map(self::ofEntry(...))->max()])
            ->filter(static fn (array $point): bool => $point['kg'] > 0)
            ->sortBy(static fn (array $point): int => $point['day']->getTimestamp())
            ->values()->all();
    }

    /** The best estimate of this entry's lift from everything logged before it, or null when it is the first. */
    public static function bestBefore(ExerciseEntry $entry): ?float
    {
        $best = self::entriesOf($entry->activityLog->user, $entry->exercise_name)
            ->filter(static fn (ExerciseEntry $earlier): bool => $earlier->id !== $entry->id && $earlier->activityLog->created_at < $entry->activityLog->created_at)
            ->map(self::ofEntry(...))
            ->max();

        return $best === null ? null : (float) $best;
    }

    /**
     * The lift he logged that the typed words name: the same name, else the
     * most often logged name that holds them ("bench" finds "Bench Press"
     * before "Wide Grip Bench Press").
     */
    public static function liftNamed(User $user, string $typed): ?string
    {
        $key = ExerciseAliases::key($typed);
        $names = $key === '' ? collect() : self::loadedEntries($user)->pluck('exercise_name')
            ->filter(static fn (string $name): bool => str_contains(ExerciseAliases::key($name), $key));

        return $names->first(static fn (string $name): bool => ExerciseAliases::key($name) === $key)
            ?? $names->countBy()->sortDesc()->keys()->first();
    }

    /**
     * The lifts with an estimate in the window, most often logged first.
     *
     * @return list<string>
     */
    public static function lifts(User $user, int $days): array
    {
        return self::loadedEntries($user)
            ->filter(static fn (ExerciseEntry $entry): bool => $entry->activityLog->logged_on->greaterThanOrEqualTo(CarbonImmutable::today()->subDays($days)) && self::ofEntry($entry) !== null)
            ->countBy('exercise_name')->sortDesc()->keys()->values()->all();
    }

    /** @return Collection<int, ExerciseEntry> */
    private static function entriesOf(User $user, string $lift): Collection
    {
        $key = ExerciseAliases::key($lift);

        return self::loadedEntries($user)->filter(static fn (ExerciseEntry $entry): bool => ExerciseAliases::key($entry->exercise_name) === $key)->values();
    }

    /** @return Collection<int, ExerciseEntry> newest first */
    private static function loadedEntries(User $user): Collection
    {
        return ExerciseEntry::query()
            ->whereHas('activityLog', static fn ($log) => $log->where('user_id', $user->id))
            ->with(['setRows', 'activityLog.user'])
            ->latest('created_at')
            ->get()
            ->toBase();
    }
}
