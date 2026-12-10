<?php

declare(strict_types=1);

namespace App\Fitness;

use App\Enums\BodyArea;
use App\Models\ExerciseEntry;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * A score per muscle group for the last week, from evidence on training
 * dose: hard sets per muscle group a week (10 or more, config
 * fitness.muscles), a set counting 1 for the muscles it mainly works and
 * 0.5 for helpers (MuscleMap). Legs weigh their cardio minutes too. Each
 * score says where it came from, last week's score, and how fresh the
 * group is today (BodyPartReadiness). Plain code, no model.
 */
final readonly class MuscleScores
{
    /** @var array<string, list<BodyArea>> */
    private const array AREAS = [
        'chest' => [BodyArea::Chest],
        'back' => [BodyArea::UpperBack, BodyArea::LowerBack],
        'shoulders' => [BodyArea::Shoulder],
        'arms' => [BodyArea::Elbow, BodyArea::Wrist],
        'legs' => [BodyArea::Knee, BodyArea::Hip],
        'core' => [BodyArea::LowerBack],
    ];

    /**
     * @return list<array{group: string, label: string, score: int, sets: float, cardio_minutes: int|null, from: list<string>, last_week: int, readiness: int}>
     */
    public static function for(User $user, ?CarbonInterface $on = null): array
    {
        $history = TrainingHistory::for($user, $on);
        $days = (int) config('fitness.muscles.window_days');
        $thisWeek = $history->within($days);
        $lastWeek = $history->within(2 * $days)->filter(static fn (ExerciseEntry $e): bool => $history->daysAgo($e) >= $days)->values();
        $parts = BodyPartReadiness::from($history);

        return array_map(static fn (MuscleGroup $group): array => [
            'group' => $group->value,
            'label' => $group->label(),
            'score' => self::score($group, $thisWeek),
            'sets' => round(self::sets($group, $thisWeek), 1),
            'cardio_minutes' => $group->countsCardio() ? self::cardioMinutes($thisWeek) : null,
            'from' => self::from($group, $thisWeek),
            'last_week' => self::score($group, $lastWeek),
            'readiness' => min(array_map($parts->of(...), self::AREAS[$group->value])),
        ], MuscleGroup::cases());
    }

    /** @param  Collection<int, ExerciseEntry>  $entries */
    private static function score(MuscleGroup $group, Collection $entries): int
    {
        $setShare = min(1.0, self::sets($group, $entries) / (float) config('fitness.muscles.weekly_sets'));

        if (! $group->countsCardio()) {
            return (int) round(100 * $setShare);
        }

        $cardioShare = min(1.0, self::cardioMinutes($entries) / (float) config('fitness.power.cardio_minutes_guideline'));

        return (int) round(100 * ($setShare + $cardioShare) / 2);
    }

    /** @param  Collection<int, ExerciseEntry>  $entries */
    private static function sets(MuscleGroup $group, Collection $entries): float
    {
        return (float) $entries->sum(static fn (ExerciseEntry $e): float => self::setsOf($e) * (MuscleMap::for($e->exercise_name)[$group->value] ?? 0.0));
    }

    /** @param  Collection<int, ExerciseEntry>  $entries */
    private static function cardioMinutes(Collection $entries): int
    {
        return (int) round($entries
            ->filter(static fn (ExerciseEntry $e): bool => MuscleMap::for($e->exercise_name) === [] && ExerciseCatalogue::trains($e->exercise_name, Quality::Endurance))
            ->sum(static fn (ExerciseEntry $e): int => (int) $e->duration_seconds) / 60);
    }

    /**
     * The exercises that gave the group most of its sets this week.
     *
     * @param  Collection<int, ExerciseEntry>  $entries
     * @return list<string>
     */
    private static function from(MuscleGroup $group, Collection $entries): array
    {
        return $entries
            ->groupBy(static fn (ExerciseEntry $e): string => $e->exercise_name)
            ->map(static fn (Collection $es): float => (float) $es->sum(static fn (ExerciseEntry $e): float => self::setsOf($e) * (MuscleMap::for($e->exercise_name)[$group->value] ?? 0.0)))
            ->filter(static fn (float $sets): bool => $sets > 0)
            ->sortDesc()
            ->keys()
            ->take(3)
            ->values()
            ->all();
    }

    private static function setsOf(ExerciseEntry $entry): float
    {
        return (float) max($entry->setRows->count(), (int) $entry->sets);
    }
}
