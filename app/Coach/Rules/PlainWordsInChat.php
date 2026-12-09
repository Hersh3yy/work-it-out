<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * Readiness numbers stay in the pictures (Hiren, 3 Dec: plain words in the
 * chat): "the shoulders are still at 40" becomes "are still recovering",
 * "is at 100" becomes "is fresh". The model kept writing them after being
 * told not to (replay of 9 Dec), so plain code words them.
 */
final readonly class PlainWordsInChat implements AnswerRule
{
    private const string AT_A_NUMBER = '/\b(is|are)\s+(still\s+)?at\s+(\d{1,3})\b/iu';

    public function apply(string $answer): string
    {
        return (string) preg_replace_callback(self::AT_A_NUMBER, static fn (array $m): string => $m[1].' '.self::words((int) $m[3]), $answer);
    }

    private static function words(int $readiness): string
    {
        return match (true) {
            $readiness >= 100 => 'fresh',
            $readiness >= 70 => 'nearly fresh',
            default => 'still recovering',
        };
    }
}
