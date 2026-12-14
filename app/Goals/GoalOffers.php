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

    /** The question that offers it. */
    public function offer(User $user, ActivityLog $log, GoalReading $reading): string
    {
        Cache::put(self::key($user), ['log_id' => $log->id, 'goal' => $reading->toArray()], now()->addHours(self::HOURS));

        return sprintf('Save "%s" on %s as a goal? Reply yes.', $reading->name, $reading->targetOn?->format('D j M Y'));
    }

    /**
     * @return array{log: ActivityLog, goal: GoalReading}|null
     */
    public function open(User $user): ?array
    {
        $offer = Cache::get(self::key($user));
        $log = is_array($offer) ? $user->activityLogs()->find($offer['log_id']) : null;

        return $log === null ? null : ['log' => $log, 'goal' => GoalReading::fromArray($offer['goal'])];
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
