<?php

declare(strict_types=1);

namespace App\Limitations;

/**
 * A message that says a body part hurts, in plain code: a pain word and a
 * body part. A question can carry it ("back felt sore, suggest some
 * stretches?"), and then the injury reader runs too, so the soreness is on
 * file before the coach answers.
 */
final class PainSaid
{
    private const string PAIN = '/\b(sore|soreness|hurts?|hurting|pain|painful|aches?|aching|stiff|tight|tweaked|strained|pulled|injured|niggle)\b/iu';

    private const string BODY = '/\b(back|neck|shoulders?|elbows?|wrists?|chest|hips?|knees?|ankles?|feet|foot|hamstrings?|calf|calves|quads?|groin|glutes?|abs|ribs?|arms?|legs?)\b/iu';

    public static function in(string $text): bool
    {
        return preg_match(self::PAIN, $text) === 1 && preg_match(self::BODY, $text) === 1;
    }
}
