<?php

declare(strict_types=1);

namespace App\Profile;

use App\Models\ExerciseEntry;
use App\Models\User;
use App\Models\WorkoutSession;

/**
 * Where this week's volume came from: each session of the week with the
 * kilograms of every exercise in it, the same sums as the week's total.
 */
final readonly class WeekVolume
{
    /**
     * @return array{total_kg: float, sessions: list<array{id: string, date: string, total_kg: float, exercises: list<array{name: string, volume_kg: float}>}>}
     */
    public static function for(User $user): array
    {
        $sessions = $user->workoutSessions()->thisWeek()->with('exerciseEntries.setRows')->orderBy('logged_at')->get();
        $rows = $sessions->map(self::session(...))->values()->all();

        return [
            'total_kg' => round(array_sum(array_column($rows, 'total_kg')), 2),
            'sessions' => $rows,
        ];
    }

    /**
     * @return array{id: string, date: string, total_kg: float, exercises: list<array{name: string, volume_kg: float}>}
     */
    private static function session(WorkoutSession $session): array
    {
        $exercises = $session->exerciseEntries
            ->map(static fn (ExerciseEntry $entry): array => ['name' => $entry->exercise_name, 'volume_kg' => round($entry->volumeKg(), 2)])
            ->values()
            ->all();

        return [
            'id' => (string) $session->id,
            'date' => $session->logged_at->toDateString(),
            'total_kg' => round(array_sum(array_column($exercises, 'volume_kg')), 2),
            'exercises' => $exercises,
        ];
    }
}
