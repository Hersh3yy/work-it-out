<?php

declare(strict_types=1);

namespace App\Coach\Review\Checks;

use App\Coach\Review\PlanUnderReview;

/** A morning message never ends with the question the one before it ended with. */
final readonly class AsksSomethingNew implements PlanCheck
{
    public function name(): string
    {
        return 'asks something new';
    }

    public function finding(PlanUnderReview $plan): ?string
    {
        $ask = $plan->turn->ask();

        return $ask !== null && $plan->previousMorningAsk !== null && mb_strtolower($ask) === mb_strtolower($plan->previousMorningAsk)
            ? 'repeats "'.$ask.'"'
            : null;
    }
}
