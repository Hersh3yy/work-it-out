<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * The morning message ends with the question plain code chose
 * (App\Coach\MorningQuestion), or with none. Whatever the model asked at
 * the end of a line is cut first, so a model that asks the same thing
 * every day never gets it through.
 */
final readonly class MorningEndsWithItsQuestion implements AnswerRule
{
    public function __construct(private ?string $question) {}

    public function apply(string $answer): string
    {
        $statements = AnswerLines::cut($answer, AnswerLines::withoutTrailingQuestions(...));

        return $this->question === null ? $statements : $statements."\n".$this->question;
    }
}
