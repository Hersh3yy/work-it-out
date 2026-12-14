<?php

declare(strict_types=1);

namespace App\Enums;

use App\Coach\Voices\CoachVoice;
use App\Coach\Voices\Guide;
use App\Coach\Voices\MorningHuddle;

/**
 * Who started a coach turn: the person asked, the coach wrote first (the
 * morning message), the coach commented on a log that asked nothing, or the
 * talking coach answered any message (its question is their own words).
 */
enum CoachTurnKind: string
{
    case Asked = 'asked';
    case Daily = 'daily';
    case Comment = 'comment';
    case Talk = 'talk';

    /** The three coaches speak together in the morning; the guide answers the rest of the day. */
    public function voice(): CoachVoice
    {
        return match ($this) {
            self::Daily => new MorningHuddle,
            self::Asked, self::Comment, self::Talk => new Guide,
        };
    }
}
