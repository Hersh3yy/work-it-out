<?php

declare(strict_types=1);

namespace App\Coach\Review;

use App\Models\CoachTurn;
use App\Models\ExerciseEntry;
use App\Models\Limitation;
use App\Models\User;
use App\Services\Exercises\ExerciseAliases;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A plan the coach wrote, with what the app knew at that moment (the lifts
 * logged before it, yesterday, the active limitations, the goals on file,
 * the morning question before it) and what was logged in the day after.
 */
final readonly class PlanUnderReview
{
    private const int HOURS_AFTER = 36;

    /**
     * @param  list<PlannedLine>  $lines
     * @param  Collection<int, ExerciseEntry>  $before  newest first
     * @param  Collection<int, ExerciseEntry>  $after
     * @param  Collection<int, Limitation>  $limitations
     */
    public function __construct(
        public CoachTurn $turn,
        public CarbonImmutable $at,
        public array $lines,
        public Collection $before,
        public Collection $after,
        public Collection $limitations,
        public bool $goalOnFile,
        public ?string $previousMorningAsk,
    ) {}

    public static function of(CoachTurn $turn): self
    {
        $at = CarbonImmutable::parse($turn->created_at);
        /** @var User $user */
        $user = $turn->user;
        $entries = ExerciseEntry::query()->with(['setRows', 'workoutSession'])
            ->whereHas('workoutSession', static fn ($q) => $q->where('user_id', $user->id))->get();

        return new self(
            turn: $turn,
            at: $at,
            lines: PlannedLine::allIn($turn->answer),
            before: $entries->filter(static fn (ExerciseEntry $e): bool => $e->created_at < $at)->sortByDesc(static fn (ExerciseEntry $e): string => self::trainedOn($e)->toDateTimeString())->values(),
            after: $entries->filter(static fn (ExerciseEntry $e): bool => $e->created_at > $at && $e->created_at <= $at->addHours(self::HOURS_AFTER))->values(),
            limitations: $user->limitations()->where('started_on', '<=', $at->toDateString())
                ->where(static fn ($q) => $q->whereNull('resolved_at')->orWhere('resolved_at', '>', $at))->get(),
            goalOnFile: $user->goals()->where('created_at', '<', $at)->exists(),
            previousMorningAsk: $turn->isDaily()
                ? $user->coachTurns()->daily()->where('created_at', '<', $at)->first()?->ask()
                : null,
        );
    }

    /** The newest logged entry of this lift known when the plan was written. */
    public function lastLogged(string $exercise): ?ExerciseEntry
    {
        return self::sameLiftIn($this->before, $exercise);
    }

    public function loggedAfter(string $exercise): ?ExerciseEntry
    {
        return self::sameLiftIn($this->after, $exercise);
    }

    /**
     * The same name first, then a name inside the other ("Cable Row" in
     * "Seated Cable Row"), which the review names. Not the catalogue: it
     * counts a leg curl as a biceps curl and a Pallof press as a press.
     *
     * @param  Collection<int, ExerciseEntry>  $entries
     */
    private static function sameLiftIn(Collection $entries, string $exercise): ?ExerciseEntry
    {
        $key = ExerciseAliases::key($exercise);
        $inside = static fn (string $other): bool => str_contains($key, $other) || str_contains($other, $key);

        return $entries->first(static fn (ExerciseEntry $e): bool => ExerciseAliases::key($e->exercise_name) === $key)
            ?? $entries->first(static fn (ExerciseEntry $e): bool => $inside(ExerciseAliases::key($e->exercise_name)));
    }

    /** @return Collection<int, ExerciseEntry> */
    public function trainedYesterday(): Collection
    {
        $yesterday = $this->at->subDay()->toDateString();

        return $this->before->filter(static fn (ExerciseEntry $e): bool => self::trainedOn($e)->toDateString() === $yesterday)->values();
    }

    public static function topKg(ExerciseEntry $entry): ?float
    {
        $loads = $entry->setRows->pluck('weight_kg')->filter(static fn (?string $kg): bool => $kg !== null)->map(static fn (string $kg): float => (float) $kg);

        return $loads->isNotEmpty() ? (float) $loads->max() : ($entry->weight_kg === null ? null : (float) $entry->weight_kg);
    }

    public static function trainedOn(ExerciseEntry $entry): CarbonImmutable
    {
        return CarbonImmutable::parse($entry->workoutSession->logged_at ?? $entry->created_at);
    }
}
