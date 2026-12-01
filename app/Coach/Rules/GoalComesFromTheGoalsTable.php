<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * A goal in the morning message is the app's line from the goals table
 * (App\Goals\GoalFacts::nearestLine), never one the model found in the
 * profile notes: Medium wrote a stale "Nearest goal: 40 kg x3 preacher
 * curls next week" every day while the goals table was empty. Every goal
 * the model wrote is cut; when there is a goal on file, the app's line
 * takes the place of the first one, in the app's words.
 */
final readonly class GoalComesFromTheGoalsTable implements AnswerRule
{
    private const string NAMES_A_GOAL = '/\bgoals?\b/iu';

    private const string GOAL_IN_BRACKETS = '/\s*\([^)]*\bgoals?\b[^)]*\)/iu';

    public function __construct(private ?string $goalLine) {}

    public function apply(string $answer): string
    {
        $quoted = $this->goalLine === null;

        return AnswerLines::cut($answer, function (string $line) use (&$quoted): string {
            $kept = $this->withoutGoal($line);

            if ($quoted || AnswerLines::isNumbered($line) || preg_match(self::NAMES_A_GOAL, $line) !== 1) {
                return $kept;
            }

            $quoted = true;

            return $kept."\n".$this->goalLine;
        });
    }

    private function withoutGoal(string $line): string
    {
        return AnswerLines::isNumbered($line)
            ? (string) preg_replace(self::GOAL_IN_BRACKETS, '', $line)
            : AnswerLines::withoutSentences($line, static fn (string $sentence): bool => preg_match(self::NAMES_A_GOAL, $sentence) === 1);
    }
}
