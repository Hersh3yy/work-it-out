<?php

declare(strict_types=1);

namespace App\Coach\Rules;

/**
 * The lines and sentences of a coach answer, for the rules that cut what
 * the model was not supposed to write. A line the cut leaves empty goes;
 * a blank line the model put between blocks stays.
 */
final class AnswerLines
{
    private const string SENTENCE_END = '/(?<=[.!?])\s+/u';

    private const string NUMBERED = '/^\s*\d+[.)]\s/u';

    /**
     * @param  callable(string): string  $cut  the line as it should stay
     */
    public static function cut(string $answer, callable $cut): string
    {
        $kept = [];

        foreach (preg_split('/\n/', $answer) ?: [] as $line) {
            $after = trim($cut($line));

            if ($after !== '' || trim($line) === '') {
                $kept[] = $after;
            }
        }

        return trim(implode("\n", $kept));
    }

    /**
     * The line without its sentences that match, numbered exercise lines untouched.
     *
     * @param  callable(string): bool  $matches
     */
    public static function withoutSentences(string $line, callable $matches): string
    {
        if (self::isNumbered($line)) {
            return $line;
        }

        return implode(' ', array_filter(self::sentences($line), static fn (string $sentence): bool => ! $matches($sentence)));
    }

    /** "Go light. How is the back?" loses "How is the back?"; a question inside the line stays. */
    public static function withoutTrailingQuestions(string $line): string
    {
        $sentences = self::sentences($line);

        while ($sentences !== [] && str_ends_with((string) end($sentences), '?')) {
            array_pop($sentences);
        }

        return implode(' ', $sentences);
    }

    public static function isNumbered(string $line): bool
    {
        return preg_match(self::NUMBERED, $line) === 1;
    }

    /**
     * @return list<string>
     */
    private static function sentences(string $line): array
    {
        return array_values(array_filter(preg_split(self::SENTENCE_END, trim($line)) ?: [], static fn (string $sentence): bool => $sentence !== ''));
    }
}
