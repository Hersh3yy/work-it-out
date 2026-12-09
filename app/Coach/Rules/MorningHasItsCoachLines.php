<?php

declare(strict_types=1);

namespace App\Coach\Rules;

use App\Coach\Voices\MorningHuddle;
use App\Enums\TrainerPersona;

/**
 * Puts the three coach lines written in plain code (App\Coach\HuddleLines)
 * after the yesterday line and the line about today, and drops any coach
 * line the model wrote itself.
 */
final readonly class MorningHasItsCoachLines implements AnswerRule
{
    private const int AFTER_LINES = 2;

    /** @param  list<string>  $lines */
    public function __construct(private array $lines) {}

    public function apply(string $answer): string
    {
        $kept = array_values(array_filter(
            preg_split('/\n/', $answer) ?: [],
            static fn (string $line): bool => ! self::isACoachLine($line),
        ));
        $head = array_slice($kept, 0, self::AFTER_LINES);
        $rest = array_slice($kept, self::AFTER_LINES);

        return trim(implode("\n", [...$head, '', ...$this->lines, '', ...$rest]));
    }

    private static function isACoachLine(string $line): bool
    {
        return array_any(TrainerPersona::cases(), static fn (TrainerPersona $coach): bool => str_starts_with(trim($line), sprintf(MorningHuddle::LINE, $coach->label())));
    }
}
