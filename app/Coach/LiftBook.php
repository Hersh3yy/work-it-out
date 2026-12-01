<?php

declare(strict_types=1);

namespace App\Coach;

use App\Models\ExerciseEntry;
use App\Models\ExerciseSet;
use App\Models\User;
use App\Services\Exercises\ExerciseAliases;
use App\Services\Exercises\ExerciseLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Every lift logged in the last weeks with its last sets and the next step,
 * computed in plain code by the brief's own rule: when every work set of the
 * last session reached its reps, one small step up (2.5 kg, 2 kg on a
 * dumbbell, 5 kg less help on an assisted machine, two reps without a load);
 * otherwise the same load until they do. The coach copies loads from here
 * instead of inventing them (coach:review on 1 Dec: 8 of 21 plans did).
 */
final readonly class LiftBook
{
    private const float BAR_STEP_KG = 2.5;

    private const float DUMBBELL_STEP_KG = 2.0;

    private const float ASSIST_STEP_KG = 5.0;

    private const int REPS_STEP = 2;

    /**
     * @return list<array{lift: string, last: string, on: string, completed: bool, next: string}>
     */
    public static function for(User $user): array
    {
        $since = CarbonImmutable::today()->subDays((int) config('coach.context.lift_book_days'));

        return ExerciseEntry::query()
            ->with(['setRows', 'activityLog'])
            ->whereHas('activityLog', static fn ($q) => $q->where('user_id', $user->id)->where('logged_on', '>=', $since->toDateString()))
            ->get()
            ->filter(static fn (ExerciseEntry $entry): bool => self::isALift($entry))
            ->sortByDesc(static fn (ExerciseEntry $entry): string => $entry->activityLog->logged_on->toDateString().$entry->created_at)
            ->unique(static fn (ExerciseEntry $entry): string => self::liftKey($entry->exercise_name))
            ->take((int) config('coach.context.lift_book_lifts'))
            ->map(self::row(...))
            ->values()
            ->all();
    }

    /**
     * @return array{lift: string, last: string, on: string, completed: bool, next: string}
     */
    private static function row(ExerciseEntry $entry): array
    {
        $completed = self::completed($entry);

        return [
            'lift' => $entry->exercise_name,
            'last' => app(ExerciseLine::class)->for($entry),
            'on' => $entry->activityLog->logged_on->toDateString(),
            'completed' => $completed,
            'next' => self::next($entry, $completed),
        ];
    }

    /** Sets and reps make a lift; a run or a hold has no next load. */
    private static function isALift(ExerciseEntry $entry): bool
    {
        return $entry->setRows->contains(static fn (ExerciseSet $set): bool => $set->reps !== null) || $entry->reps !== null;
    }

    /** "Preacher Curls" and "Preacher Curl" are one lift. */
    private static function liftKey(string $name): string
    {
        return rtrim(ExerciseAliases::key($name), 's');
    }

    /** Every set at the top load reached the reps of the first of them (warm-up sets below it do not count). */
    private static function completed(ExerciseEntry $entry): bool
    {
        $work = self::workSets($entry);

        if ($work->isEmpty()) {
            return true;
        }

        $target = (int) $work->first()->reps;

        return $work->every(static fn (ExerciseSet $set): bool => (int) $set->reps >= $target);
    }

    /** @return Collection<int, ExerciseSet> */
    private static function workSets(ExerciseEntry $entry): Collection
    {
        $top = self::topKg($entry);

        return $entry->setRows->filter(static fn (ExerciseSet $set): bool => $top === null || (float) $set->weight_kg === $top)->values();
    }

    private static function topKg(ExerciseEntry $entry): ?float
    {
        $loads = $entry->setRows->pluck('weight_kg')->filter()->map(static fn (string $kg): float => (float) $kg);

        return $loads->isNotEmpty() ? (float) $loads->max() : ($entry->weight_kg === null ? null : (float) $entry->weight_kg);
    }

    private static function next(ExerciseEntry $entry, bool $completed): string
    {
        $sets = max($entry->setRows->count(), (int) $entry->sets, 1);
        $work = self::workSets($entry);
        $reps = $work->isEmpty() ? (int) $entry->reps : (int) $work->first()->reps;
        $kg = self::topKg($entry);

        if ($kg === null || $entry->bodyweight) {
            return sprintf('%dx%d', $sets, $completed ? $reps + self::REPS_STEP : $reps);
        }

        $step = match (true) {
            ! $completed => 0.0,
            $entry->assisted => -self::ASSIST_STEP_KG,
            str_contains(ExerciseAliases::key($entry->exercise_name), 'dumbbell') => self::DUMBBELL_STEP_KG,
            default => self::BAR_STEP_KG,
        };

        return sprintf('%dx%d @ %s%s', $sets, $reps, self::kg(max(0.0, $kg + $step)), $entry->assisted ? ' assist' : '');
    }

    private static function kg(float $kg): string
    {
        return rtrim(rtrim(number_format($kg, 2, '.', ''), '0'), '.').' kg';
    }
}
