<?php

declare(strict_types=1);

namespace App\Goals;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * A goal the talking coach heard and offers to save: kept for a few hours
 * until they say yes (GoalOfferAnswer), so nothing becomes a goal they did
 * not mean (14 Dec: "skip squats, do them tomorrow" became a goal).
 */
final readonly class GoalOffers
{
    private const int HOURS = 6;

    /** The question that offers it: a sport day or an event is a battle, the rest a goal. */
    public function offer(User $user, ?ActivityLog $log, GoalReading $reading): string
    {
        Cache::put(self::key($user), ['log_id' => $log?->id, 'goal' => $reading->toArray()], now()->addHours(self::HOURS));
        $day = $reading->targetOn?->isToday() === true ? 'today' : 'on '.$reading->targetOn?->format('D j M Y');

        return in_array($reading->kind, [GoalKind::Sport, GoalKind::Event], true)
            ? sprintf('Make %s %s a battle? Reply yes.', $reading->name, $day)
            : sprintf('Save "%s" %s as a goal? Reply yes.', $reading->name, $day);
    }

    /**
     * @return array{log: ActivityLog|null, goal: GoalReading}|null
     */
    public function open(User $user): ?array
    {
        $offer = Cache::get(self::key($user));

        return is_array($offer) ? ['log' => $offer['log_id'] === null ? null : $user->activityLogs()->find($offer['log_id']), 'goal' => GoalReading::fromArray($offer['goal'])] : null;
    }

    public function forget(User $user): void
    {
        Cache::forget(self::key($user));
    }

    private static function key(User $user): string
    {
        return 'goal-offer:'.$user->id;
    }
}
