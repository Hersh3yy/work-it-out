<?php

declare(strict_types=1);

namespace App\Limitations;

use App\Enums\BodyArea;

/** The body parts a text names, as one word each ("lower back" and "back" are both back). */
final class BodyWords
{
    private const string BODY = '/\b(back|neck|shoulders?|elbows?|wrists?|chest|hips?|knees?|ankles?|feet|foot|hamstrings?|calf|calves|quads?|groin|glutes?|abs|ribs?|arms?|legs?)\b/iu';

    /** @return list<string> */
    public static function in(string $text): array
    {
        preg_match_all(self::BODY, mb_strtolower($text), $m);

        return array_values(array_unique(array_map(self::singular(...), $m[1])));
    }

    public static function of(BodyArea $area): string
    {
        return match ($area) {
            BodyArea::LowerBack, BodyArea::UpperBack => 'back',
            default => $area->value,
        };
    }

    private static function singular(string $word): string
    {
        return match ($word) {
            'feet' => 'foot', 'calves' => 'calf',
            default => rtrim($word, 's') === 'ab' || rtrim($word, 's') === 'gluteu' ? $word : rtrim($word, 's'),
        };
    }
}
