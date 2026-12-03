<?php

declare(strict_types=1);

namespace App\Fitness;

use App\Enums\BodyArea;
use App\Enums\LimitationSeverity;
use App\Models\ExerciseEntry;
use App\Models\Limitation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * HP per body part: the readiness step table of the qualities applied to
 * each area by what the catalogue says each exercise loads, so a squat
 * today leaves the hip and the lower back tired for tomorrow's deadlift
 * while the shoulders stay fresh (game direction, decision 3: muscle
 * groups need 48 to 72 hours). A limitation on the area caps it the same
 * way it caps a quality. It lightens the day; it never blocks.
 */
final readonly class BodyPartReadiness
{
    /**
     * @param  array<string, array{area: BodyArea, value: int, by: list<string>, on: ?string, limited: bool}>  $parts
     */
    private function __construct(private array $parts) {}

    public static function for(User $user, ?CarbonInterface $on = null): self
    {
        return self::from(TrainingHistory::for($user, $on));
    }

    public static function from(TrainingHistory $history): self
    {
        $parts = [];

        foreach (BodyArea::cases() as $area) {
            if ($area !== BodyArea::Other) {
                $parts[$area->value] = self::part($history, $area);
            }
        }

        return new self($parts);
    }

    public function of(BodyArea $area): int
    {
        return $this->parts[$area->value]['value'];
    }

    /**
     * The parts below full, lowest first, each with what tired it.
     *
     * @return list<array{area: string, readiness: int, trained_by: list<string>, trained_on: ?string, limited: bool}>
     */
    public function recovering(): array
    {
        $tired = array_filter($this->parts, static fn (array $part): bool => $part['value'] < (int) config('fitness.readiness.full'));
        uasort($tired, static fn (array $a, array $b): int => $a['value'] <=> $b['value']);

        return array_values(array_map(static fn (array $part): array => [
            'area' => $part['area']->label(),
            'readiness' => $part['value'],
            'trained_by' => $part['by'],
            'trained_on' => $part['on'],
            'limited' => $part['limited'],
        ], $tired));
    }

    /** "Body parts still recovering: hip 40, knee 40 (Squat, Mon 30 Nov), lower back 40 (Squat, Mon 30 Nov; limitation). Every other part is fresh." */
    public function line(): string
    {
        $recovering = $this->recovering();

        if ($recovering === []) {
            return 'Every body part is fresh.';
        }

        return 'Body parts still recovering: '.implode(', ', array_map(self::words(...), $recovering)).'. Every other part is fresh.';
    }

    /** @param  array{area: string, readiness: int, trained_by: list<string>, trained_on: ?string, limited: bool}  $part */
    private static function words(array $part): string
    {
        $why = array_filter([
            $part['trained_by'] === [] ? null : implode(' and ', $part['trained_by']).', '.CarbonImmutable::parse((string) $part['trained_on'])->format('D j M'),
            $part['limited'] ? 'limitation' : null,
        ]);

        return sprintf('%s %d%s', $part['area'], $part['readiness'], $why === [] ? '' : ' ('.implode('; ', $why).')');
    }

    /** @return array{area: BodyArea, value: int, by: list<string>, on: ?string, limited: bool} */
    private static function part(TrainingHistory $history, BodyArea $area): array
    {
        $loading = $history->lastLoading($area);
        $trainedOn = $loading->isEmpty() ? null : $history->on->subDays($history->daysAgo($loading->first()));
        $value = $trainedOn === null
            ? (int) config('fitness.readiness.full')
            : (int) (config('fitness.readiness.after_training.'.$history->daysAgo($loading->first())) ?? config('fitness.readiness.full'));
        $cap = self::cap($history, $area);

        return [
            'area' => $area,
            'value' => $cap === null ? $value : min($value, $cap),
            'by' => $value < (int) config('fitness.readiness.full') ? $loading->map(static fn (ExerciseEntry $e): string => $e->exercise_name)->unique()->values()->all() : [],
            'on' => $value < (int) config('fitness.readiness.full') ? $trainedOn?->toDateString() : null,
            'limited' => $cap !== null,
        ];
    }

    private static function cap(TrainingHistory $history, BodyArea $area): ?int
    {
        $limitation = $history->activeLimitations->first(static fn (Limitation $l): bool => $l->body_area === $area);

        if ($limitation === null) {
            return null;
        }

        return (int) config('fitness.readiness.limitation_cap.'.($limitation->severity ?? LimitationSeverity::Moderate)->value);
    }
}
