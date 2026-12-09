<?php

declare(strict_types=1);

namespace App\Coach\Rules;

use App\Coach\Review\PlannedLine;
use App\Enums\BodyArea;
use App\Fitness\ExerciseCatalogue;

/**
 * The morning session leaves alone what is still recovering: a numbered
 * exercise that loads a body part below the threshold is taken out and the
 * rest renumbered (the model put an overhead press on a recovering
 * shoulder after reading that the shoulder rests, replay of 9 Dec). With
 * nothing left the session becomes a walk. A plan they ask for is theirs and
 * is left as they asked.
 */
final readonly class MorningSparesRecoveringParts implements AnswerRule
{
    public const string WALK = '1. Easy walk 20 min (everything you train is still recovering).';

    private const string NUMBERED = '/^\s*\d+[.)]\s*/u';

    /** @param  list<BodyArea>  $resting */
    public function __construct(private array $resting) {}

    public function apply(string $answer): string
    {
        $lines = preg_split('/\n/', $answer) ?: [];
        $hadExercises = false;
        $kept = [];
        $number = 0;

        foreach ($lines as $line) {
            if (preg_match(self::NUMBERED, $line) !== 1) {
                $kept[] = $line;

                continue;
            }

            $hadExercises = true;

            if (! $this->rests($line)) {
                $kept[] = (string) preg_replace(self::NUMBERED, (++$number).'. ', $line);
            }
        }

        if ($hadExercises && $number === 0) {
            $kept[] = self::WALK;
        }

        return implode("\n", $kept);
    }

    private function rests(string $line): bool
    {
        $exercise = PlannedLine::allIn($line)[0]->exercise ?? trim((string) preg_replace(self::NUMBERED, '', $line));

        return array_intersect(array_map(static fn (BodyArea $a): string => $a->value, ExerciseCatalogue::areasFor($exercise)), array_map(static fn (BodyArea $a): string => $a->value, $this->resting)) !== [];
    }
}
