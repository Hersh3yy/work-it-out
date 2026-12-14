<?php

declare(strict_types=1);

namespace App\Coach;

use App\Coach\Rules\AnswerRule;
use App\Coach\Rules\BarelyIsAFewLines;
use App\Coach\Rules\KeepsTheirExercises;
use App\Coach\Rules\PlanHasItsSkeleton;

/**
 * How much the talking coach suggests, read from each message (Hiren, 14 Dec:
 * "i go and say what i wanna do, and take some suggestions"): barely for a
 * log, partly when they bring their own outline, fully when they leave the
 * session to the coach, answer for a question. Each level carries the named
 * checks on its shape (Strategy).
 *
 * @see https://refactoring.guru/design-patterns/strategy
 */
enum SuggestLevel: string
{
    case Barely = 'barely';
    case Partly = 'partly';
    case Fully = 'fully';
    case Answer = 'answer';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @param  list<string>  $theirExercises  what they named themselves
     * @return list<AnswerRule>
     */
    public function rules(array $theirExercises): array
    {
        return match ($this) {
            self::Barely => [new BarelyIsAFewLines],
            self::Partly => [new KeepsTheirExercises($theirExercises)],
            self::Fully => [new PlanHasItsSkeleton],
            self::Answer => [],
        };
    }

    /** Only a session the coach chose itself is checked against what was logged afterwards. */
    public function isAPlan(): bool
    {
        return $this === self::Fully || $this === self::Partly;
    }
}
