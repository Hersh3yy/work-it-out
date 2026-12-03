<?php

declare(strict_types=1);

namespace App\Conversation\Commands;

use App\Fitness\WeekFocusChoice;
use App\Models\User;
use Carbon\CarbonImmutable;

/** /focus lifting|endurance|recovery: what this week (or, on a Sunday, the coming one) leans on. */
final readonly class FocusCommand implements ChatCommand
{
    public const string ASK = 'Pick what the week leans on: /focus lifting, /focus endurance or /focus recovery.';

    public function names(): array
    {
        return ['focus'];
    }

    public function menuDescription(): string
    {
        return 'Pick what this week leans on: lifting, endurance or recovery';
    }

    public function reply(User $user, string $argument = ''): string
    {
        $energy = WeekFocusChoice::energyFor($argument);

        if ($energy === null) {
            $current = WeekFocusChoice::thisWeek($user);

            return ($current === null ? '' : 'This week leans on '.WeekFocusChoice::words($current).'. ').self::ASK;
        }

        $focus = WeekFocusChoice::choose($user, $energy);
        $week = CarbonImmutable::parse($focus->week_of)->isSameDay(CarbonImmutable::today()->startOfWeek()) ? 'This week' : 'The week of '.$focus->week_of->format('j M');

        return sprintf('%s leans on %s: %s plans it with you. Change it any time this week with /focus.', $week, WeekFocusChoice::words($energy), $energy->coach()->label());
    }
}
