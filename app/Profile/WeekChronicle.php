<?php

declare(strict_types=1);

namespace App\Profile;

use App\Fitness\Crew;
use App\Goals\Battle;
use App\Goals\WeekTarget;
use App\Models\ActivityLog;
use App\Models\ExerciseEntry;
use App\Models\ExerciseSet;
use App\Models\Goal;
use App\Models\User;
use App\Services\Exercises\ExerciseAliases;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a week was, in plain code, for the Sunday chronicle: the seven days
 * and what each held, the lifts that beat their best from before the week,
 * the levels gained since the week began, and the battles (dated goals)
 * that closed in it.
 */
final readonly class WeekChronicle
{
    /**
     * @param  list<array{day: string, trained: list<string>}>  $days
     * @param  list<array{lift: string, kg: float, before: float}>  $records
     * @param  list<array{member: string, from: int, to: int}>  $levels
     * @param  list<string>  $battles
     */
    private function __construct(
        public CarbonImmutable $monday,
        public array $days,
        public array $records,
        public array $levels,
        public array $battles,
    ) {}

    public static function for(User $user, ?CarbonImmutable $inWeek = null): self
    {
        $monday = ($inWeek ?? CarbonImmutable::today())->startOfWeek();
        $sunday = $monday->endOfWeek();
        $logs = $user->activityLogs()->with('exerciseEntries.setRows')
            ->whereDate('logged_on', '>=', $monday->toDateString())->whereDate('logged_on', '<=', $sunday->toDateString())->get();

        return new self(
            monday: $monday,
            days: self::days($monday, $logs),
            records: self::records($user, $monday, $logs),
            levels: self::levels($user, $monday),
            battles: [WeekTarget::for($user, $monday)->verdict(), ...$user->goals()->whereDate('target_on', '>=', $monday->toDateString())->whereDate('target_on', '<=', $sunday->toDateString())->get()
                ->map(static fn (Goal $goal): string => Battle::of($goal)->verdict ?? ucfirst($goal->name).' on '.$goal->target_on?->format('D j M').', still to come.')->values()->all()],
        );
    }

    public function sessions(): int
    {
        return count(array_filter($this->days, static fn (array $day): bool => $day['trained'] !== []));
    }

    /**
     * @param  Collection<int, ActivityLog>  $logs
     * @return list<array{day: string, trained: list<string>}>
     */
    private static function days(CarbonImmutable $monday, Collection $logs): array
    {
        return array_map(static function (int $offset) use ($monday, $logs): array {
            $day = $monday->addDays($offset);
            $names = $logs->filter(static fn (ActivityLog $log): bool => $log->logged_on->isSameDay($day))
                ->flatMap(static fn (ActivityLog $log): Collection => $log->exerciseEntries->pluck('exercise_name'))
                ->unique()->values()->all();

            return ['day' => $day->toDateString(), 'trained' => $names];
        }, range(0, 6));
    }

    /**
     * @param  Collection<int, ActivityLog>  $logs
     * @return list<array{lift: string, kg: float, before: float}>
     */
    private static function records(User $user, CarbonImmutable $monday, Collection $logs): array
    {
        $before = $user->activityLogs()->with('exerciseEntries.setRows')->where('logged_on', '<', $monday->toDateString())->get()
            ->flatMap(static fn (ActivityLog $log): Collection => $log->exerciseEntries)
            ->groupBy(static fn (ExerciseEntry $e): string => self::liftKey($e->exercise_name))
            ->map(static fn (Collection $entries): float => (float) $entries->map(self::topKg(...))->max());

        return $logs->flatMap(static fn (ActivityLog $log): Collection => $log->exerciseEntries)
            ->filter(static fn (ExerciseEntry $e): bool => ! $e->assisted && self::topKg($e) > 0)
            ->groupBy(static fn (ExerciseEntry $e): string => self::liftKey($e->exercise_name))
            ->map(static fn (Collection $entries, string $key): array => [
                'lift' => (string) $entries->first()?->exercise_name,
                'kg' => (float) $entries->map(self::topKg(...))->max(),
                'before' => (float) ($before[$key] ?? 0.0),
            ])
            ->filter(static fn (array $row): bool => $row['before'] > 0 && $row['kg'] > $row['before'])
            ->values()->all();
    }

    /**
     * The crew members whose level rose between the eve of the week and its last day (or today).
     *
     * @return list<array{member: string, from: int, to: int}>
     */
    private static function levels(User $user, CarbonImmutable $monday): array
    {
        $start = array_column(Crew::for($user, $monday->subDay()), 'level', 'label');
        $end = array_column(Crew::for($user, CarbonImmutable::today()->min($monday->endOfWeek())), 'level', 'label');

        return array_values(array_filter(array_map(
            static fn (string $label, int $level): array => ['member' => $label, 'from' => (int) ($start[$label] ?? 0), 'to' => $level],
            array_keys($end),
            $end,
        ), static fn (array $row): bool => $row['to'] > $row['from']));
    }

    private static function topKg(ExerciseEntry $entry): float
    {
        $sets = $entry->setRows->map(static fn (ExerciseSet $set): float => (float) $set->weight_kg);

        return $sets->isNotEmpty() ? (float) $sets->max() : (float) $entry->weight_kg;
    }

    /** "Preacher Curls" and "Preacher Curl" are one lift. */
    private static function liftKey(string $name): string
    {
        return rtrim(ExerciseAliases::key($name), 's');
    }
}
