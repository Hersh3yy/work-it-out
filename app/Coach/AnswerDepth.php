<?php

declare(strict_types=1);

namespace App\Coach;

use App\Coach\Rules\AnswerRule;
use App\Coach\Rules\PlanHasItsSkeleton;

/**
 * How much room a coach answer gets, decided in plain code from the
 * question (no extra AI call): a quick yes/no or tip, a session or a what
 * to do next, or an explanation of why or how something works. Each depth
 * carries its own output-token budget, length instruction and the named
 * rules that check its shape (Strategy).
 *
 * @see https://refactoring.guru/design-patterns/strategy
 */
enum AnswerDepth: string
{
    case Quick = 'quick';
    case Plan = 'plan';
    case Explain = 'explain';

    private const string ASKS_WHY_OR_HOW = '/\b(why|how (does|do|is|come|can)|what (does|is|are|happens)|explain|waarom|hoe (werkt|kan|komt)|wat (doet|is))\b/iu';

    private const string ASKS_WHAT_TO_DO = '/\b(plan|routine|session|workout|program|schedule|schema|suggest|exercises?|oefeningen|what (should|do|can|could|would) i (do|train|lift)|what (to )?do|wat (moet|kan|zal) ik doen|what weight|which weight|welk gewicht|how (heavy|much weight)|weight per|hoeveel kilo|\d+\s*(min|minutes|mins|minuten)\b|\d+\s*(things|exercises|moves|dingen))\b|\bsuperset\b/iu';

    public static function for(string $question): self
    {
        return match (true) {
            (bool) preg_match(self::ASKS_WHY_OR_HOW, $question) => self::Explain,
            (bool) preg_match(self::ASKS_WHAT_TO_DO, $question) => self::Plan,
            default => self::Quick,
        };
    }

    /**
     * Output budget. Generous on purpose: thinking models count their
     * reasoning against it, and a cut-off answer is worse than a long one.
     */
    public function maxTokens(): int
    {
        return match ($this) {
            self::Quick => (int) config('coach.max_tokens.quick', 800),
            self::Plan => (int) config('coach.max_tokens.plan', 1500),
            self::Explain => (int) config('coach.max_tokens.explain', 2000),
        };
    }

    /**
     * The named checks on an answer of this depth, applied before it is kept.
     *
     * @return list<AnswerRule>
     */
    public function rules(): array
    {
        return match ($this) {
            self::Plan => [new PlanHasItsSkeleton],
            default => [],
        };
    }

    public function instruction(): string
    {
        return match ($this) {
            self::Quick => 'This is a quick question: answer in at most 5 short lines, the most useful thing first.',
            self::Plan => <<<'PLAN'
They want to know what to do. Write a session they can walk in with, in exactly this shape and nothing else:
Line 1: what today is for, one line that reacts to what they just said or logged (today, also_said, planned) and to their last 7 days and their limitation.
Line 2: "Warm-up: " and one line.
Then one numbered line per exercise, "1. Exercise sets x reps @ kg", the load from their numbers, fitting the time or count they gave; a line may end with a short reason in brackets.
Last line: one ask, a number you are missing or how the limitation felt, or nothing.
If the question is narrower than a session (a weight for one exercise, a day off or not), answer that in the same specifics and no warm-up: the line it is about, then the ask.
PLAN,
            self::Explain => 'They want to understand: explain plainly in at most 12 short lines, with one concrete picture or comparison, tied to their own situation in CONTEXT.',
        };
    }
}
