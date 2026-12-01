<?php

declare(strict_types=1);

namespace App\Coach\Review\Checks;

use App\Coach\Review\PlanUnderReview;
use App\Models\ExerciseEntry;

/** The plan does not say yesterday went unlogged or was rest when a session was logged. */
final readonly class ReadsYesterdayRight implements PlanCheck
{
    private const string DENIES = '/\b(yesterday|monday|tuesday|wednesday|thursday|friday|saturday|sunday)(\'s)?\b[^.\n]{0,40}\b(not logged|was rest|was a rest|rest as planned|skipped|missed)\b/iu';

    public function name(): string
    {
        return 'reads yesterday right';
    }

    public function finding(PlanUnderReview $plan): ?string
    {
        $trained = $plan->trainedYesterday();

        if ($trained->isEmpty() || ! preg_match(self::DENIES, $plan->turn->answer, $m)) {
            return null;
        }

        return sprintf('says "%s" but %s was logged', $m[0], $trained->map(static fn (ExerciseEntry $e): string => $e->exercise_name)->unique()->implode(', '));
    }
}
