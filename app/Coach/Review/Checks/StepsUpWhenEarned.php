<?php

declare(strict_types=1);

namespace App\Coach\Review\Checks;

use App\Coach\Review\PlannedLine;
use App\Coach\Review\PlanUnderReview;

/**
 * The brief's own progression rule: a lift whose last logged sets reached
 * the planned load and sets moves a small step up instead of repeating.
 */
final readonly class StepsUpWhenEarned implements PlanCheck
{
    public function name(): string
    {
        return 'steps up when earned';
    }

    public function finding(PlanUnderReview $plan): ?string
    {
        $repeats = array_values(array_filter(array_map(fn (PlannedLine $line): ?string => $this->repeat($plan, $line), $plan->lines)));

        return $repeats === [] ? null : implode('; ', $repeats);
    }

    private function repeat(PlanUnderReview $plan, PlannedLine $line): ?string
    {
        $last = $line->kg === null ? null : $plan->lastLogged($line->exercise);

        if ($last === null || $last->assisted || PlanUnderReview::topKg($last) !== $line->kg) {
            return null;
        }

        $setsDone = max($last->setRows->count(), (int) $last->sets);
        $repsDone = (int) ($last->setRows->min('reps') ?? $last->reps);

        return $setsDone >= $line->sets && $repsDone >= $line->reps
            ? sprintf('%s: same as %s, completed', $line->words(), PlanUnderReview::trainedOn($last)->format('j M'))
            : null;
    }
}
