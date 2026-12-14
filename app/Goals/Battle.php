<?php

declare(strict_types=1);

namespace App\Goals;

use App\Fitness\Crew;
use App\Fitness\Member;
use App\Models\ActivityLog;
use App\Models\ExerciseEntry;
use App\Models\ExerciseSet;
use App\Models\Goal;
use App\Services\Exercises\ExerciseAliases;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A dated goal as a battle (game direction, decision 6): the crew members
 * it demands, how prepared each is, the time left and its phase; once the
 * date has passed, the verdict. A test (a lift, a distance) is won when a
 * logged result in its last week reached the number in the goal's words;
 * an event or a sport day is how ready each member arrived (SportCrew says
 * which members a sport calls on). Plain code, no model.
 */
final readonly class Battle
{
    private const int RESULT_WINDOW_DAYS = 7;

    /** @var array<string, Member> words of a lift goal => the member that lifts it */
    private const array LIFT_MEMBERS = [
        'squat' => Member::Squat, 'deadlift' => Member::Hinge, 'clean' => Member::Hinge,
        'bench' => Member::Push, 'overhead press' => Member::Push,
        'pull-up' => Member::Pull, 'pullup' => Member::Pull, 'chin-up' => Member::Pull, 'row' => Member::Pull,
    ];

    /**
     * @param  list<array<string, mixed>>  $members  crew rows for the demanded members, each with a preparedness
     */
    private function __construct(
        public Goal $goal,
        public array $members,
        public ?int $daysLeft,
        public ?GoalPhase $phase,
        public ?string $verdict,
    ) {}

    public static function of(Goal $goal): self
    {
        $date = $goal->target_on === null ? null : CarbonImmutable::parse($goal->target_on)->startOfDay();
        $closed = $date !== null && $date->isBefore(CarbonImmutable::today());
        $crew = collect(Crew::for($goal->user, $closed ? $date : null))->keyBy('member');
        $members = array_map(static fn (Member $m): array => [...$crew[$m->value], 'preparedness' => self::preparedness($crew[$m->value]['power'])->label()], self::demanded($goal));
        $daysLeft = $closed || $date === null ? null : (int) CarbonImmutable::today()->diffInDays($date);

        return new self(
            goal: $goal,
            members: $members,
            daysLeft: $daysLeft,
            phase: $daysLeft === null ? null : GoalPhase::for($daysLeft),
            verdict: $closed ? self::verdict($goal, $date, $members) : null,
        );
    }

    /** @return list<Member> */
    public static function demanded(Goal $goal): array
    {
        return match ($goal->kind) {
            GoalKind::Event => [Member::Run, Member::Hold],
            GoalKind::Distance => [Member::Run],
            GoalKind::Carry => [Member::Hinge, Member::Hold],
            GoalKind::Bodyweight => [Member::Run, Member::Squat],
            GoalKind::Lift => [self::liftMember($goal)],
            GoalKind::Sport => SportCrew::for($goal->name),
        };
    }

    private static function liftMember(Goal $goal): Member
    {
        $words = mb_strtolower($goal->name.' '.$goal->description);

        foreach (self::LIFT_MEMBERS as $word => $member) {
            if (str_contains($words, $word)) {
                return $member;
            }
        }

        return Member::Squat;
    }

    private static function preparedness(?float $power): Preparedness
    {
        return match (true) {
            $power === null => Preparedness::NotMeasured,
            $power >= (float) config('fitness.goals.ready_at') => Preparedness::Ready,
            $power >= (float) config('fitness.goals.close_at') => Preparedness::Close,
            default => Preparedness::NotYet,
        };
    }

    /** @param  list<array<string, mixed>>  $members */
    private static function verdict(Goal $goal, CarbonImmutable $date, array $members): string
    {
        return match (true) {
            $goal->kind === GoalKind::Lift && self::target($goal, 'kg') !== null => self::liftVerdict($goal, $date, (float) self::target($goal, 'kg')),
            $goal->kind === GoalKind::Distance && self::target($goal, 'm') !== null => self::distanceVerdict($goal, $date, (float) self::target($goal, 'm')),
            default => self::arrival($goal, $members),
        };
    }

    private static function liftVerdict(Goal $goal, CarbonImmutable $date, float $kg): string
    {
        $word = ExerciseAliases::key((string) array_search(self::liftMember($goal), self::LIFT_MEMBERS, true));
        $best = (float) self::entriesBefore($goal, $date)
            ->filter(static fn (ExerciseEntry $e): bool => str_contains(ExerciseAliases::key($e->exercise_name), $word) && ! $e->assisted)
            ->map(static fn (ExerciseEntry $e): float => (float) ($e->setRows->max(static fn (ExerciseSet $s): float => (float) $s->weight_kg) ?? $e->weight_kg))
            ->max();

        return $best >= $kg
            ? sprintf('Won: %s, %s kg on the bar (the goal was %s kg).', $goal->name, self::number($best), self::number($kg))
            : sprintf('Not yet: %s, best %s kg in its last week (the goal was %s kg).', $goal->name, self::number($best), self::number($kg));
    }

    private static function distanceVerdict(Goal $goal, CarbonImmutable $date, float $meters): string
    {
        $longest = (float) self::entriesBefore($goal, $date)->max(static fn (ExerciseEntry $e): int => (int) $e->distance_meters);

        return $longest >= $meters
            ? sprintf('Won: %s, %s km covered (the goal was %s km).', $goal->name, self::number($longest / 1000), self::number($meters / 1000))
            : sprintf('Not yet: %s, longest %s km in its last week (the goal was %s km).', $goal->name, self::number($longest / 1000), self::number($meters / 1000));
    }

    /** @param  list<array<string, mixed>>  $members */
    private static function arrival(Goal $goal, array $members): string
    {
        return sprintf('%s: you arrived with %s.', ucfirst($goal->name), implode(', ', array_map(
            static fn (array $m): string => sprintf('%s %s (HP %d)', $m['label'], $m['hp'] >= 100 ? 'fresh' : ($m['hp'] >= 70 ? 'a little tired' : 'tired'), $m['hp']),
            $members,
        )));
    }

    /** The number in the goal's own words: "squat 100 kg", "5k in 8 weeks", "10 km". */
    private static function target(Goal $goal, string $unit): ?float
    {
        $words = mb_strtolower($goal->name.' '.$goal->description);

        if ($unit === 'kg') {
            return preg_match('/(\d+(?:[.,]\d+)?)\s*kg\b/u', $words, $m) === 1 ? (float) str_replace(',', '.', $m[1]) : null;
        }

        return preg_match('/(\d+(?:[.,]\d+)?)\s*(km|k)\b/u', $words, $m) === 1 ? (float) str_replace(',', '.', $m[1]) * 1000 : null;
    }

    /** @return Collection<int, ExerciseEntry> */
    private static function entriesBefore(Goal $goal, CarbonImmutable $date): Collection
    {
        return $goal->user->activityLogs()->with('exerciseEntries.setRows')
            ->whereDate('logged_on', '>=', $date->subDays(self::RESULT_WINDOW_DAYS)->toDateString())
            ->whereDate('logged_on', '<=', $date->toDateString())
            ->get()
            ->flatMap(static fn (ActivityLog $log): Collection => $log->exerciseEntries);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
    }
}
