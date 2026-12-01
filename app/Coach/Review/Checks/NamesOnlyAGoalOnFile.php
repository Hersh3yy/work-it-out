<?php

declare(strict_types=1);

namespace App\Coach\Review\Checks;

use App\Coach\Review\PlanUnderReview;

/** A goal in the plan comes from the goals table, never from the profile notes. */
final readonly class NamesOnlyAGoalOnFile implements PlanCheck
{
    private const string GOAL = '/[^.\n]*\bgoal\b[^.\n]*/iu';

    public function name(): string
    {
        return 'goal on file';
    }

    public function finding(PlanUnderReview $plan): ?string
    {
        return ! $plan->goalOnFile && preg_match(self::GOAL, $plan->turn->answer, $m)
            ? 'names "'.trim($m[0]).'" with no goal on file'
            : null;
    }
}
