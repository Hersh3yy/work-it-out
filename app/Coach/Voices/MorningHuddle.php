<?php

declare(strict_types=1);

namespace App\Coach\Voices;

use App\Enums\TrainerPersona;

/**
 * The morning message as a huddle: the model writes the line about today
 * and the session; each of the three coaches gets one line, written in
 * plain code from the numbers (App\Coach\HuddleLines).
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
        return 'You write the morning message for one person on Telegram: one line about what today is for, then the session. The app adds a line from each of their three coaches ('.implode(', ', array_map(
            static fn (TrainerPersona $coach): string => sprintf('%s for %s', $coach->label(), $coach->speaksFor()),
            TrainerPersona::cases(),
        )).') after your first line, written from their numbers.';
    }

    public function voice(): string
    {
        return 'Plain, warm and brief. Write no coach lines yourself and no line starting with a coach\'s name. After the line about today: the warm-up and the numbered session (or the rest or walk instruction), written once.';
    }
}
