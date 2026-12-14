<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * A log gets a receipt and at most a line or two back, never a session: a
 * numbered list is dropped and the rest cut to two lines. Logged when it
 * had to cut, so a chatty model shows up in the log.
 */
final readonly class BarelyIsAFewLines implements AnswerRule
{
    private const int MAX_LINES = 2;

    private const string NUMBERED = '/^\d+[.)]\s/';

    public function apply(string $answer): string
    {
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\n+/', $answer) ?: []), static fn (string $line): bool => $line !== ''));
        $kept = array_slice(array_values(array_filter($lines, static fn (string $line): bool => preg_match(self::NUMBERED, $line) !== 1)), 0, self::MAX_LINES);

        if (count($kept) < count($lines)) {
            logger()->notice('Coach said more than a few lines to a log', ['lines' => count($lines)]);
        }

        return implode("\n", $kept);
    }
}
