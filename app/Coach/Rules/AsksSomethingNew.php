<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * An answer's question back is cut when it is about the same body part as
 * the coach's last question, or about a body part that has healed: the
 * 9 Dec audit found the lower back asked about three times in a row,
 * a week after it was marked healed.
 */
final readonly class AsksSomethingNew implements AnswerRule
{
    /** @param  list<string>  $healed */
    public function __construct(
        private ?string $lastAsk,
        private array $healed,
    ) {}

    public function apply(string $answer): string
    {
        return AnswerLines::cut($answer, fn (string $line): string => QuestionLine::is($line) && $this->stale($line) ? '' : $line);
    }

    private function stale(string $line): bool
    {
        return QuestionLine::sameTopic($line, $this->lastAsk) || QuestionLine::aboutHealed($line, $this->healed);
    }
}
