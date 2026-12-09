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
    case Routine = 'routine';
    case Numbers = 'numbers';

    /** What the classifier may say a message asks for (ClassifierAgent); "none" asks nothing. */
    public const array ASKED_FOR = ['session', 'routine', 'numbers', 'explain', 'quick', 'none'];

    private const string ASKS_WHY_OR_HOW = '/\b(why|how (does|do|is|come|can)|what (does|is|are|happens)|explain|waarom|hoe (werkt|kan|komt)|wat (doet|is))\b/iu';

    private const string ASKS_WHAT_TO_DO = '/\b(plan|routine|session|workout|program|schedule|schema|suggest|exercises?|oefeningen|what (should|do|can|could|would) i (do|train|lift)|what (to )?do|wat (moet|kan|zal) ik doen|what weight|which weight|welk gewicht|how (heavy|much weight)|weight per|hoeveel kilo|\d+\s*(min|minutes|mins|minuten)\b|\d+\s*(things|exercises|moves|dingen))\b|\bsuperset\b/iu';

    /** The depth the classifier read from what they want, or null when it asked nothing or said something else. */
    public static function askedFor(string $answer): ?self
    {
        return match ($answer) {
            'session' => self::Plan,
            'routine' => self::Routine,
            'numbers' => self::Numbers,
            'explain' => self::Explain,
            'quick' => self::Quick,
            default => null,
        };
    }

    /** The fallback when the classifier gave no answer kind (rules, an older model): the question's own words. */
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
            self::Routine => (int) config('coach.max_tokens.routine', 800),
            self::Numbers => (int) config('coach.max_tokens.numbers', 400),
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
They want a session to do. What they asked for beats this shape: when they named the exercises or the minutes, keep to them. Write a session they can walk in with, in this shape:
Line 1: what today is for, one line that reacts to what they just said or logged (today, also_said, planned) and to their last 7 days and their limitation.
Line 2: "Warm-up: " and one line.
Then one numbered line per exercise, "1. Exercise sets x reps @ kg", the load from their numbers, fitting the time or count they gave; a line may end with a short reason in brackets.
Last line: one ask, a number you are missing or how the limitation felt, or nothing.
If the question is narrower than a session (a weight for one exercise, a day off or not), answer that in the same specifics and no warm-up: the line it is about, then the ask.
PLAN,
            self::Explain => 'They want to understand: explain plainly in at most 12 short lines, with one concrete picture or comparison, tied to their own situation in CONTEXT.',
            self::Routine => 'They want movements without weights (stretches, mobility, a warm-up or cool-down, something for a sore or stiff spot): one line saying what it is for, then numbered moves with seconds or reps (per side where it applies), each with what it does in a few words, at most 6 moves, no kg and no gym machines; then at most one ask. When a body part is sore, keep every move gentle and pain-free and say to stop if it hurts more.',
            self::Numbers => 'They want numbers for lifts they named: one line per lift, "Exercise sets x reps @ kg", from lift_book (a lift not in it: a light start marked new). Nothing else: no warm-up, no extra exercises. When your previous answer already gave these numbers, say so in a few words and repeat only them.',
        };
    }
}
