<?php

declare(strict_types=1);

namespace App\Coach\Rules;

use App\Limitations\BodyWords;

/**
 * A line of a coach answer that asks something: it ends with a question mark,
 * or opens with a question word, because the model often drops the mark
 * ("How was the lower back during yoga"). Two asks are the same topic when
 * they name the same body part.
 */
final class QuestionLine
{
    private const string OPENS_A_QUESTION = '/^(how|what|which|when|where|why|did|do|does|is|are|was|were|can|could|would|will|any|have|has)\b/iu';

    public static function is(string $line): bool
    {
        $line = trim($line);

        return str_ends_with($line, '?') || preg_match(self::OPENS_A_QUESTION, $line) === 1;
    }

    public static function sameTopic(string $line, ?string $earlier): bool
    {
        return $earlier !== null && array_intersect(BodyWords::in($line), BodyWords::in($earlier)) !== [];
    }

    /** @param  list<string>  $healed  body words of limitations healed with nothing active there */
    public static function aboutHealed(string $line, array $healed): bool
    {
        return array_intersect(BodyWords::in($line), $healed) !== [];
    }
}
