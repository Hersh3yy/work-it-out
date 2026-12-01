<?php

declare(strict_types=1);

namespace App\Coach\Voices;

use App\Enums\TrainerPersona;

/**
 * The morning message as a huddle: each of the three coaches gets one line
 * on their own qualities today, in their own voice, then the session.
 */
final readonly class MorningHuddle implements CoachVoice
{
    /** "Lt. Surge: ...", one line per coach, in this order. */
    public const string LINE = '%s: ';

    public function label(): string
    {
        return 'the morning huddle';
    }

    public function introduction(): string
    {
        return 'You write the morning message for one person on Telegram. Their three coaches speak in it, one line each, in this order: '.implode(', ', array_map(
            static fn (TrainerPersona $coach): string => sprintf('%s (%s)', $coach->label(), $coach->speaksFor()),
            TrainerPersona::cases(),
        )).'.';
    }

    public function voice(): string
    {
        $coaches = implode("\n\n", array_map(
            static fn (TrainerPersona $coach): string => $coach->label().":\n".$coach->voice(),
            TrainerPersona::cases(),
        ));

        return <<<VOICE
The shape: after the line that says what today is for, exactly three lines, one per coach in the order above, each starting with the coach's name and a colon ("Lt. Surge: ", "Shen: ", "Latika: "). Each is one short sentence in that coach's voice about today for their own qualities: what is fresh or still recovering, quoting the readiness numbers the app adds, and what they want from today. Each coach names only their own qualities, never another coach's (power is Lt. Surge's, core is Shen's). A coach whose qualities have nothing today says so in a few words. The coaches never talk about yesterday or about what was or was not logged; the app has said it. Then the warm-up and the numbered session (or the rest or walk instruction), written once, not per coach.

How each coach sounds (style only):

{$coaches}
VOICE;
    }
}
