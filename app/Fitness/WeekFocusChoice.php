<?php

declare(strict_types=1);

namespace App\Fitness;

use App\Models\User;
use App\Models\WeekFocus;
use Carbon\CarbonImmutable;

/**
 * The weekly pick of which energy leads: chosen in plain words ("lifting",
 * "endurance", "recovery", or a coach's name), for this week, or for the
 * coming one when it is chosen on a Sunday after the chronicle. Choosing
 * again in the same week changes it; an unused week leaves nothing behind.
 */
final readonly class WeekFocusChoice
{
    /** @var array<string, Energy> */
    private const array WORDS = [
        'lifting' => Energy::Lift, 'lift' => Energy::Lift, 'strength' => Energy::Lift, 'surge' => Energy::Lift,
        'endurance' => Energy::Last, 'last' => Energy::Last, 'cardio' => Energy::Last, 'shen' => Energy::Last,
        'recovery' => Energy::Heal, 'heal' => Energy::Heal, 'mobility' => Energy::Heal, 'latika' => Energy::Heal,
    ];

    public static function energyFor(string $words): ?Energy
    {
        $word = mb_strtolower(trim(str_replace('lt.', '', mb_strtolower($words))));

        return self::WORDS[$word] ?? null;
    }

    /** The Monday a pick made now counts for. */
    public static function weekPickedNow(): CarbonImmutable
    {
        $today = CarbonImmutable::today();

        return $today->isSunday() ? $today->addDay() : $today->startOfWeek();
    }

    public static function choose(User $user, Energy $energy): WeekFocus
    {
        $week = self::weekPickedNow();
        $focus = self::forWeek($user, $week) ?? new WeekFocus(['user_id' => $user->id, 'week_of' => $week]);
        $focus->fill(['energy' => $energy])->save();

        return $focus;
    }

    /** What this week leans on, if anything was picked for it. */
    public static function thisWeek(User $user): ?Energy
    {
        return self::forWeek($user, CarbonImmutable::today()->startOfWeek())?->energy;
    }

    public static function forWeek(User $user, CarbonImmutable $monday): ?WeekFocus
    {
        return WeekFocus::query()->where('user_id', $user->id)->whereDate('week_of', $monday->toDateString())->first();
    }

    public static function words(Energy $energy): string
    {
        return match ($energy) {
            Energy::Lift => 'lifting',
            Energy::Last => 'endurance',
            Energy::Heal => 'recovery',
        };
    }
}
