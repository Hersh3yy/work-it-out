<?php

declare(strict_types=1);

namespace App\Coach;

use App\Models\User;
use App\Models\WorkoutSession;
use App\Services\Exercises\ExerciseLine;
use Carbon\CarbonImmutable;

/**
 * The line the morning message opens with: what was trained yesterday, from
 * the workout sessions, worded as the receipts word it. Medium told people
 * "Yesterday's plan was not logged" on mornings after a logged session, so
 * this is said by plain code and the model is kept off the subject.
 */
final readonly class YesterdayLine
{
    public const string NOTHING = 'Yesterday: no workout logged.';

    private const string A_WORKOUT_WITHOUT_EXERCISES = 'a workout';

    public function __construct(private ExerciseLine $lines) {}

    public function for(User $user): string
    {
        $trained = $user->workoutSessions()->with('exerciseEntries')
            ->whereDate('logged_at', CarbonImmutable::yesterday()->toDateString())
            ->oldest('logged_at')
            ->get()
            ->flatMap(fn (WorkoutSession $session): array => $session->exerciseEntries->isEmpty()
                ? [self::A_WORKOUT_WITHOUT_EXERCISES]
                : $this->lines->forAll($session->exerciseEntries))
            ->all();

        return $trained === [] ? self::NOTHING : 'Yesterday: '.implode('; ', $trained).'.';
    }
}
