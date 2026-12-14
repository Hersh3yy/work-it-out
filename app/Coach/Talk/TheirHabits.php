<?php

declare(strict_types=1);

namespace App\Coach\Talk;

use App\Coach\LoggedAfterwards;
use App\Coach\SuggestLevel;
use App\Enums\CoachTurnKind;
use App\Models\CoachTurn;
use App\Models\User;

/**
 * How this person tends to use the coach, counted in plain code: how much
 * they let it suggest lately, and whether they train the morning plans (all or part of one counts). The
 * talking coach leans on it when a message could go either way (someone who
 * always brings their own outline gets their outline kept).
 */
final class TheirHabits
{
    private const int DAYS = 30;

    private const int MORNINGS = 7;

    /**
     * @return array{asked_lately: array<string, int>, morning_plans_trained: string}
     */
    public static function for(User $user): array
    {
        return [
            'asked_lately' => self::levels($user),
            'morning_plans_trained' => self::mornings($user),
        ];
    }

    /** @return array<string, int> */
    private static function levels(User $user): array
    {
        $counts = $user->coachTurns()->where('kind', CoachTurnKind::Talk)->where('created_at', '>=', now()->subDays(self::DAYS))
            ->pluck('depth')->countBy()->all();

        return array_filter(array_map(static fn (string $level): int => (int) ($counts[$level] ?? 0), array_combine(SuggestLevel::values(), SuggestLevel::values())));
    }

    /** Mornings with a session in them, and how many of those were trained the same day. */
    private static function mornings(User $user): string
    {
        $mornings = $user->coachTurns()->where('kind', CoachTurnKind::Daily)->limit(self::MORNINGS)->get();
        $logs = $user->activityLogs()->with('exerciseEntries')->where('created_at', '>=', $mornings->last()->created_at ?? now())->get();
        $verdicts = $mornings->map(static fn (CoachTurn $morning): ?string => LoggedAfterwards::verdict(
            $morning->answer,
            $logs->where('created_at', '>', $morning->created_at)->where('created_at', '<', $morning->created_at->copy()->endOfDay())
                ->flatMap->exerciseEntries->pluck('exercise_name'),
        ))->filter();

        return sprintf('%d of the last %d', $verdicts->reject(static fn (string $verdict): bool => $verdict === LoggedAfterwards::NO)->count(), $verdicts->count());
    }
}
