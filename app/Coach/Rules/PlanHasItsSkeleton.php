<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * A session plan has a shape the person can walk in with: a first line
 * saying what today is for, a warm-up line, numbered exercises with sets x
 * reps and a load in kg, and at most one question. Counted here in plain
 * code; a miss is logged with what was missing, never sent back to the
 * model, so a bad night of the model shows up in the log and not as
 * a second call the person waits for. An answer with fewer than two set
 * lines (a rest day, one weight for one lift) is not a session and only
 * has to keep to one question.
 */
final readonly class PlanHasItsSkeleton implements AnswerRule
{
    private const int LINES_THAT_MAKE_A_SESSION = 2;

    private const string NUMBERED = '/^\s*\d+[.)]\s/m';

    private const string SETS = '/\d+\s*[x×]\s*\d+/u';

    private const string EXERCISE_LINE = '/^\s*\d+[.)]\s.*\d+\s*[x×]\s*\d+.*\d+(?:[.,]\d+)?\s*kg\b/miu';

    private const string WARM_UP = '/\bwarm[\s-]?up\b/iu';

    public function apply(string $answer): string
    {
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\n+/', $answer) ?: [])));
        $isASession = count(array_filter($lines, static fn (string $line): bool => preg_match(self::SETS, $line) === 1)) >= self::LINES_THAT_MAKE_A_SESSION;
        $missing = array_keys(array_filter([
            'first line saying what today is for' => $isASession && preg_match(self::NUMBERED, $lines[0]) === 1,
            'warm-up line' => $isASession && preg_match(self::WARM_UP, $answer) !== 1,
            'numbered exercises with sets x reps and kg' => $isASession && preg_match(self::EXERCISE_LINE, $answer) !== 1,
            'at most one question' => count(array_filter($lines, static fn (string $line): bool => str_ends_with($line, '?'))) > 1,
        ]));

        if ($missing !== []) {
            logger()->notice('Coach plan missed its skeleton', ['missing' => $missing, 'lines' => count($lines)]);
        }

        return $answer;
    }
}
