<?php

declare(strict_types=1);

namespace App\Interpretation;

/**
 * What a part of a log message is when it is not a set: the reader types
 * it, plain code decides what each kind means for the receipt, the coach
 * and the plan for a later day (Strategy).
 *
 * @see https://refactoring.guru/design-patterns/strategy
 */
enum AsideKind: string
{
    /** A past load or ability: "you were on 100 kg before the back issue". */
    case History = 'history';

    /** Why they did it this way: "light, for mobility". */
    case Reason = 'reason';

    /** What they plan to do, with the day when they named one. */
    case Intention = 'intention';

    /** How it went or feels: "heavy for you", "felt great". */
    case Feeling = 'feeling';

    /** Something they ask the coach: "two more things, suggest". */
    case Question = 'question';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** The receipt repeats what was read; a question is for the coach to answer. */
    public function showsInReceipt(): bool
    {
        return $this !== self::Question;
    }
}
