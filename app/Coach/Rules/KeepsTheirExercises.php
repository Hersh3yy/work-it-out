<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * When they bring their own outline ("tricep pulldown, Arnold press and
 * something else"), every exercise they named stays in the answer and only
 * the gaps are filled. Checked in plain code; a dropped one is logged with
 * its name, never sent back to the model.
 */
final readonly class KeepsTheirExercises implements AnswerRule
{
    private const int SHORTEST_WORD = 4;

    /**
     * @param  list<string>  $theirs
     */
    public function __construct(private array $theirs) {}

    public function apply(string $answer): string
    {
        $said = self::words($answer);
        $dropped = array_values(array_filter($this->theirs, static fn (string $name): bool => ! self::mentions($said, $name)));

        if ($dropped !== []) {
            logger()->notice('Coach dropped exercises they named', ['dropped' => $dropped]);
        }

        return $answer;
    }

    /** "Arnold press" is in "3. Arnold Press 4x10 @ 18 kg"; "rows" is in "cable row". */
    private static function mentions(string $answer, string $name): bool
    {
        $words = array_filter(explode(' ', self::words($name)), static fn (string $word): bool => mb_strlen($word) >= self::SHORTEST_WORD);

        return $words !== [] && array_all($words, static fn (string $word): bool => str_contains($answer, rtrim($word, 's')));
    }

    private static function words(string $text): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', mb_strtolower($text)));
    }
}
