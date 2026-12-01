<?php

declare(strict_types=1);

namespace App\Coach\Voices;

/**
 * Who speaks in a coach answer: one of the three coaches, the guide who
 * answers through the day, or the three coaches together in the morning
 * huddle. Style and shape only; the facts and the rules are the same for all.
 */
interface CoachVoice
{
    public function label(): string;

    /** The first line of the instructions: who the model is in this answer. */
    public function introduction(): string;

    public function voice(): string;
}
