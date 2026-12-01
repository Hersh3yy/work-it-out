<?php

declare(strict_types=1);

namespace App\Coach\Review\Checks;

use App\Coach\Review\PlannedLine;
use App\Coach\Review\PlanUnderReview;

/**
 * Every load in the plan starts from a logged lift: a lift never logged gets
 * a load from nowhere, and a load more than a step below the last one drops
 * work that was done. An assisted lift is left out: less help is progress.
 */
final readonly class LoadComesFromTheirNumbers implements PlanCheck
{
    private const float STEP_DOWN_ALLOWED = 0.9;

    public function name(): string
    {
        return 'load from their numbers';
    }

    public function finding(PlanUnderReview $plan): ?string
    {
        $misses = array_values(array_filter(array_map(fn (PlannedLine $line): ?string => $this->miss($plan, $line), $plan->lines)));

        return $misses === [] ? null : implode('; ', $misses);
    }

    private function miss(PlanUnderReview $plan, PlannedLine $line): ?string
    {
        if ($line->kg === null) {
            return null;
        }

        $last = $plan->lastLogged($line->exercise);
        $lastKg = $last === null ? null : PlanUnderReview::topKg($last);

        return match (true) {
            $last === null => $line->words().': never logged',
            $last->assisted => null,
            $lastKg !== null && $line->kg < $lastKg * self::STEP_DOWN_ALLOWED => sprintf('%s: below the last %s of %s on %s', $line->words(), PlannedLine::kg($lastKg), $last->exercise_name, PlanUnderReview::trainedOn($last)->format('j M')),
            default => null,
        };
    }
}
