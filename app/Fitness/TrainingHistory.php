<?php

declare(strict_types=1);

namespace App\Fitness;

use App\Enums\BodyArea;
use App\Models\ExerciseEntry;
use App\Models\Limitation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What a person trained in the weeks up to one day, loaded once, so every
 * measure reads the same rows as of the same day.
 */
final readonly class TrainingHistory
{
    /**
     * @param  Collection<int, ExerciseEntry>  $entries  each with its workout session and set rows
     * @param  Collection<int, Limitation>  $activeLimitations
     */
    private function __construct(
        public CarbonImmutable $on,
        private Collection $entries,
        public ?float $bodyWeightKg,
        public Collection $activeLimitations,
        public bool $hasEverTrained,
    ) {}

    public static function for(User $user, ?CarbonInterface $on = null): self
    {
        $day = CarbonImmutable::parse($on ?? today())->startOfDay();
        $sessions = $user->workoutSessions()
            ->where('logged_at', '<=', $day->endOfDay())
            ->where('logged_at', '>', $day->subDays((int) config('fitness.history_days'))->endOfDay())
            ->with('exerciseEntries.setRows')
            ->get();

        return new self(
            $day,
            $sessions->flatMap(static fn ($session): Collection => $session->exerciseEntries->each->setRelation('workoutSession', $session))->values(),
            self::bodyWeightOn($user, $day),
            $user->limitations()->whereDate('started_on', '<=', $day->toDateString())
                ->where(static fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $day->endOfDay()))
                ->get(),
            $user->workoutSessions()->where('logged_at', '<=', $day->endOfDay())->exists(),
        );
    }

    /**
     * Entries from the last $days days, today included.
     *
     * @return Collection<int, ExerciseEntry>
     */
    public function within(int $days): Collection
    {
        return $this->entries->filter(fn (ExerciseEntry $entry): bool => $this->daysAgo($entry) < $days)->values();
    }

    /**
     * @return Collection<int, ExerciseEntry>
     */
    public function training(Quality $quality, int $days): Collection
    {
        return $this->within($days)->filter(static fn (ExerciseEntry $entry): bool => ExerciseCatalogue::trains($entry->exercise_name, $quality))->values();
    }

    public function daysAgo(ExerciseEntry $entry): int
    {
        return (int) $entry->workoutSession->logged_at->copy()->startOfDay()->diffInDays($this->on);
    }

    /** The newest day in this history the quality was trained, if any. */
    public function lastTrained(Quality $quality): ?CarbonImmutable
    {
        $daysAgo = $this->training($quality, (int) config('fitness.history_days'))->map($this->daysAgo(...))->min();

        return $daysAgo === null ? null : $this->on->subDays($daysAgo);
    }

    /**
     * The newest entries in this history that loaded the area (by what the
     * catalogue says each exercise loads), all from that one day.
     *
     * @return Collection<int, ExerciseEntry>
     */
    public function lastLoading(BodyArea $area): Collection
    {
        $loading = $this->entries->filter(static fn (ExerciseEntry $entry): bool => in_array($area, ExerciseCatalogue::areasFor($entry->exercise_name), true));
        $newest = $loading->map($this->daysAgo(...))->min();

        return $newest === null ? collect() : $loading->filter(fn (ExerciseEntry $entry): bool => $this->daysAgo($entry) === $newest)->values();
    }

    /** Days in the last $days without a workout session. */
    public function restDaysIn(int $days): int
    {
        $trainedDays = $this->within($days)->map(fn (ExerciseEntry $entry): int => $this->daysAgo($entry))->unique()->count();

        return $days - $trainedDays;
    }

    private static function bodyWeightOn(User $user, CarbonImmutable $day): ?float
    {
        $weighIn = $user->bodyWeightLogs()->whereDate('logged_at', '<=', $day->toDateString())->latest('logged_at')->value('weight_kg');
        $weight = $weighIn ?? $user->current_weight_kg;

        return $weight === null ? null : (float) $weight;
    }
}
