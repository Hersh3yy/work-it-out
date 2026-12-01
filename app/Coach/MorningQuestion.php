<?php

declare(strict_types=1);

namespace App\Coach;

use App\Models\Limitation;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The one question the morning message ends with, decided in plain code
 * (Mistral Medium ended every morning of two weeks with the same back
 * question and never asked the body weight): the body weight when none was
 * logged in the last 7 days, else how an active limitation feels when
 * nothing was said about it in the last 2 days, never the question the
 * previous morning message ended with, otherwise none. "The last N days"
 * counts today, so a word yesterday keeps the limitation question away.
 */
final readonly class MorningQuestion
{
    public const string BODY_WEIGHT = 'What do you weigh this morning?';

    private const string HOW_THE_AREA_FEELS = 'How does the %s feel today?';

    private const string HOW_YOU_FEEL = 'How are you feeling today?';

    private const int WEIGHT_DAYS = 7;

    private const int LIMITATION_DAYS = 2;

    public static function for(User $user): ?string
    {
        $previousAsk = $user->coachTurns()->daily()->first()?->ask();
        $due = array_filter([self::bodyWeight($user), self::limitation($user)]);

        return array_find($due, static fn (string $question): bool => $previousAsk === null || self::words($question) !== self::words($previousAsk));
    }

    private static function bodyWeight(User $user): ?string
    {
        $weighed = $user->bodyWeightLogs()->where('logged_at', '>=', self::daysBack(self::WEIGHT_DAYS)->toDateString())->exists();

        return $weighed ? null : self::BODY_WEIGHT;
    }

    private static function limitation(User $user): ?string
    {
        $quiet = $user->limitations()->active()->with('updates')->latest('started_on')->get()
            ->first(static fn (Limitation $limitation): bool => self::lastWordOn($limitation)->lt(self::daysBack(self::LIMITATION_DAYS)));

        return $quiet === null ? null : self::howItFeels($quiet);
    }

    /** Telling us it hurts is a word on it too, so the morning after the report does not ask again. */
    private static function lastWordOn(Limitation $limitation): CarbonImmutable
    {
        $started = $limitation->started_on->toImmutable();
        $updated = $limitation->updates->first()?->logged_on->toImmutable();

        return $updated === null ? $started : $started->max($updated);
    }

    private static function howItFeels(Limitation $limitation): string
    {
        return $limitation->isIllness() || $limitation->body_area === null
            ? self::HOW_YOU_FEEL
            : sprintf(self::HOW_THE_AREA_FEELS, $limitation->areaLabel());
    }

    private static function daysBack(int $days): CarbonImmutable
    {
        return CarbonImmutable::today()->subDays($days - 1);
    }

    private static function words(string $line): string
    {
        return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($line)));
    }
}
