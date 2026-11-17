<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * One named check on what the coach wrote, applied before the turn is
 * stored or sent: a sentence you can read, a class you can test. It may
 * trim the answer to its shape; what it could not fix it logs as a miss.
 */
interface AnswerRule
{
    public function apply(string $answer): string;
}
