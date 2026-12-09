<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * A comment on a log is at most two lines with at most one question back,
 * never the question the coach's last message ended with (nor one on the
 * same body part, nor one on a healed body part), and no question
 * at all when the receipt already asked one. Cut here in plain code, so a
 * long-winded model never costs the person a scroll at the gym.
 */
final readonly class CommentIsTwoLinesAndOneAsk implements AnswerRule
{
    private const int MAX_LINES = 2;

    public function __construct(
        private ?string $lastAsk = null,
        private bool $askingAllowed = true,
        /** @var list<string> */
        private array $healed = [],
    ) {}

    public function apply(string $answer): string
    {
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\n+/', $answer) ?: []), static fn (string $line): bool => $line !== ''));
        $kept = [];
        $asked = false;

        foreach ($lines as $line) {
            if (! QuestionLine::is($line)) {
                $kept[] = $line;

                continue;
            }

            if ($asked || ! $this->askingAllowed || $this->isTheLastAsk($line)) {
                continue;
            }

            $kept[] = $line;
            $asked = true;
        }

        $shaped = array_slice($kept, 0, self::MAX_LINES);

        if ($shaped !== $lines) {
            logger()->notice('Coach comment cut to shape', ['lines' => count($lines), 'kept' => count($shaped), 'asking_allowed' => $this->askingAllowed]);
        }

        return implode("\n", $shaped);
    }

    private function isTheLastAsk(string $line): bool
    {
        return ($this->lastAsk !== null && self::words($line) === self::words($this->lastAsk))
            || QuestionLine::sameTopic($line, $this->lastAsk)
            || QuestionLine::aboutHealed($line, $this->healed);
    }

    private static function words(string $line): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($line)));
    }
}
