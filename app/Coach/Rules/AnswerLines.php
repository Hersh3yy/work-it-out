<?php

declare(strict_types=1);

namespace App\Coach\Rules;

use App\Coach\Voices\MorningHuddle;
use App\Enums\TrainerPersona;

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

        [$speaker, $said] = self::speakerAndWords($line);
        $kept = implode(' ', array_filter(self::sentences($said), static fn (string $sentence): bool => ! $matches($sentence)));

        return $kept === '' ? '' : $speaker.$kept;
    }

    /**
     * A huddle line "Shen: ..." keeps its coach's name in front of whatever
     * survives the cut, and goes whole when nothing does.
     *
     * @return array{0: string, 1: string}
     */
    private static function speakerAndWords(string $line): array
    {
        foreach (TrainerPersona::cases() as $coach) {
            $speaker = sprintf(MorningHuddle::LINE, $coach->label());

            if (str_starts_with(trim($line), $speaker)) {
                return [$speaker, mb_substr(trim($line), mb_strlen($speaker))];
            }
        }

        return ['', $line];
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
