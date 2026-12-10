<?php

declare(strict_types=1);

namespace App\Goals;

use App\Enums\LogType;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The battle every week holds: the days trained against the person's own
 * target (users.training_days_per_week; without one, the WHO 2020 minimum of
 * two muscle-strengthening days a week). Won the day the target is reached;
 * lost when the week ends short of it. Plain code.
 */
final readonly class WeekTarget
{
    /** WHO 2020: muscle-strengthening activity on two or more days a week. */
    public const int WHO_MINIMUM_DAYS = 2;

    /** @param  list<string>  $trainedDays  dates, Monday first */
    private function __construct(
        public CarbonImmutable $monday,
        public int $target,
        public array $trainedDays,
    ) {}

    public static function for(User $user, ?CarbonImmutable $inWeek = null): self
    {
        $monday = ($inWeek ?? CarbonImmutable::today())->startOfWeek();
        $days = $user->activityLogs()
            ->where('log_type', LogType::Workout->value)
            ->whereDate('logged_on', '>=', $monday->toDateString())
            ->whereDate('logged_on', '<=', $monday->endOfWeek()->toDateString())
            ->pluck('logged_on')
            ->map(static fn ($day): string => CarbonImmutable::parse($day)->toDateString())
            ->unique()->sort()->values()->all();

        return new self($monday, (int) ($user->training_days_per_week ?: self::WHO_MINIMUM_DAYS), $days);
    }

    public function done(): int
    {
        return count($this->trainedDays);
    }

    public function won(): bool
    {
        return $this->done() >= $this->target;
    }

    public function isOver(): bool
    {
        return CarbonImmutable::today()->isAfter($this->monday->endOfWeek());
    }

    public function daysLeft(): int
    {
        return $this->isOver() ? 0 : (int) CarbonImmutable::today()->diffInDays($this->monday->endOfWeek()->startOfDay()) + 1;
    }

    /** "Weekly battle won: 3 of 3 training days." */
    public function verdict(): string
    {
        return match (true) {
            $this->won() => sprintf('Weekly battle won: %d of %d training days.', $this->done(), $this->target),
            $this->isOver() => sprintf('Weekly battle lost: %d of %d training days. A new one starts Monday.', $this->done(), $this->target),
            default => sprintf('This week: %d of %d training days, %d %s left.', $this->done(), $this->target, $this->daysLeft(), $this->daysLeft() === 1 ? 'day' : 'days'),
        };
    }
}
