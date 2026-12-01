<?php

declare(strict_types=1);

namespace App\Coach\Review\Checks;

use App\Coach\Review\PlanUnderReview;

/** One thing a good plan does, checked in plain code; null when the plan does it. */
interface PlanCheck
{
    public function name(): string;

    public function finding(PlanUnderReview $plan): ?string;
}
