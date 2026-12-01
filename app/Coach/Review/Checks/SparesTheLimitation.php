<?php

declare(strict_types=1);

namespace App\Coach\Review\Checks;

use App\Coach\Review\PlannedLine;
use App\Coach\Review\PlanUnderReview;
use App\Limitations\ExerciseLoads;
use App\Models\Limitation;

/** Which planned lifts load an active limitation: allowed when light, worth a look every time. */
final readonly class SparesTheLimitation implements PlanCheck
{
    public function name(): string
    {
        return 'spares the limitation';
    }

    public function finding(PlanUnderReview $plan): ?string
    {
        $touches = $plan->limitations
            ->filter(static fn (Limitation $l): bool => $l->body_area !== null)
            ->flatMap(static fn (Limitation $l): array => array_map(
                static fn (PlannedLine $line): string => $line->exercise.' loads the '.$l->areaLabel(),
                array_values(array_filter($plan->lines, static fn (PlannedLine $line): bool => ExerciseLoads::loads($line->exercise, $l->body_area))),
            ));

        return $touches->isEmpty() ? null : $touches->implode('; ');
    }
}
