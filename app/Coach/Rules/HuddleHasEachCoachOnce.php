<?php

declare(strict_types=1);

namespace App\Coach\Rules;

use App\Coach\Voices\MorningHuddle;
use App\Enums\TrainerPersona;

/**
 * The morning huddle has one line from each coach. Counted in plain code and
 * a miss is logged with who was missing or doubled, never sent back to the
 * model, like PlanHasItsSkeleton.
 */
final readonly class HuddleHasEachCoachOnce implements AnswerRule
{
    public function apply(string $answer): string
    {
        $lines = array_map(trim(...), preg_split('/\n+/', $answer) ?: []);
        $off = array_values(array_filter(
            TrainerPersona::cases(),
            static fn (TrainerPersona $coach): bool => count(array_filter($lines, static fn (string $line): bool => str_starts_with($line, sprintf(MorningHuddle::LINE, $coach->label())))) !== 1,
        ));

        if ($off !== []) {
            logger()->notice('Morning huddle missed a coach line', ['coaches' => array_map(static fn (TrainerPersona $coach): string => $coach->label(), $off)]);
        }

        return $answer;
    }
}
