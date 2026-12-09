<?php

declare(strict_types=1);

namespace App\Coach;

use App\Coach\Voices\MorningHuddle;
use App\Enums\TrainerPersona;
use App\Fitness\BodyPartReadiness;
use App\Fitness\Crew;
use App\Fitness\ExerciseCatalogue;
use App\Fitness\Member;
use App\Fitness\WeekFocusChoice;
use App\Models\ExerciseEntry;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The three coach lines of the morning message, written in plain code from
 * the person's numbers (the model copied its own lines word for word five
 * mornings running, audit of 9 Dec): Lt. Surge names the freshest lift and
 * its next step from the lift book, Shen the last run and the hold, Latika
 * what is still recovering. Plain words: the chat carries no game numbers.
 */
final readonly class HuddleLines
{
    private const int FRESH_ENOUGH = 70;

    /** @return list<string> */
    public static function for(User $user): array
    {
        $crew = collect(Crew::for($user))->keyBy('member');
        $leads = WeekFocusChoice::thisWeek($user)?->coach();

        return [
            self::line(TrainerPersona::LtSurge, self::lifts($user, $crew->all()), $leads),
            self::line(TrainerPersona::Shen, self::lasting($user, $crew->all()), $leads),
            self::line(TrainerPersona::Latika, self::recovering($user), $leads),
        ];
    }

    private static function line(TrainerPersona $coach, string $said, ?TrainerPersona $leads): string
    {
        return sprintf(MorningHuddle::LINE, $coach->label()).$said.($leads === $coach ? ' This week leads with me.' : '');
    }

    /** @param  array<string, array<string, mixed>>  $crew */
    private static function lifts(User $user, array $crew): string
    {
        $book = LiftBook::for($user);
        $lifts = array_filter([Member::Squat, Member::Hinge, Member::Push, Member::Pull], static fn (Member $m): bool => $crew[$m->value]['hp'] >= self::FRESH_ENOUGH);
        usort($lifts, static fn (Member $a, Member $b): int => [$crew[$b->value]['hp'], $crew[$b->value]['level']] <=> [$crew[$a->value]['hp'], $crew[$a->value]['level']]);

        foreach ($lifts as $member) {
            $next = collect($book)->first(static fn (array $row): bool => ExerciseCatalogue::hasPattern($row['lift'], $member->pattern()));

            if ($next !== null) {
                return sprintf('%s is %s. Next: %s %s.', $member->label(), self::freshness($crew[$member->value]['hp']), $next['lift'], $next['next']);
            }
        }

        $tired = array_map(static fn (Member $m): string => mb_strtolower($m->label()), array_filter([Member::Squat, Member::Hinge, Member::Push, Member::Pull], static fn (Member $m): bool => $crew[$m->value]['hp'] < self::FRESH_ENOUGH));

        return $tired === [] ? 'No lift on record to build on yet; log one and I set the load.' : 'The heavy lifts rest today: '.implode(', ', $tired).' still recovering.';
    }

    /** @param  array<string, array<string, mixed>>  $crew */
    private static function lasting(User $user, array $crew): string
    {
        $run = ExerciseEntry::query()->with('activityLog')->whereHas('activityLog', static fn ($q) => $q->where('user_id', $user->id))
            ->where('distance_meters', '>', 0)->latest('created_at')->first();
        $legs = self::freshness($crew[Member::Run->value]['hp']);
        $hold = $crew[Member::Hold->value]['best']['longest_hold_seconds'] ?? null;

        $runLine = $run === null
            ? 'No run on record yet.'
            : sprintf('Last run %s in %s on %s; the legs are %s.', self::distance((int) $run->distance_meters), self::time((int) $run->duration_seconds), CarbonImmutable::parse($run->activityLog->logged_on)->format('D j M'), $legs);

        return $runLine.($hold === null ? '' : sprintf(' Core: a %d second hold to beat.', (int) $hold));
    }

    private static function recovering(User $user): string
    {
        $parts = BodyPartReadiness::for($user)->recovering();

        if ($parts === []) {
            return 'Everything is fresh. A few minutes of stretching after the session is enough.';
        }

        $names = array_map(static fn (array $p): string => $p['area'], array_slice($parts, 0, 3));
        $limited = array_filter($parts, static fn (array $p): bool => $p['limited']);

        return sprintf('%s still recovering%s; keep them light today.', ucfirst(implode(', ', $names)), $limited === [] ? '' : ', one of them on file as sore');
    }

    private static function freshness(int $hp): string
    {
        return match (true) {
            $hp >= 100 => 'fresh',
            $hp >= self::FRESH_ENOUGH => 'nearly fresh',
            default => 'still recovering',
        };
    }

    private static function distance(int $meters): string
    {
        return $meters >= 1000 ? rtrim(rtrim(number_format($meters / 1000, 2, '.', ''), '0'), '.').' km' : $meters.' m';
    }

    private static function time(int $seconds): string
    {
        return $seconds <= 0 ? 'an unknown time' : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }
}
