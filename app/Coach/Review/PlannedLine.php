<?php

declare(strict_types=1);

namespace App\Coach\Review;

/** One numbered exercise of a coach plan, "2. Dumbbell Row 5x5 @ 36 kg", read back into its parts. */
final readonly class PlannedLine
{
    private const string LINE = '/^\s*\d+[.)]\s*(?<name>[^\d(:@\n]+?)\s+(?<sets>\d+)\s*[x×]\s*(?<reps>\d+)(?:[^@\n]*?(?:@|\bat\b)\s*(?<kg>\d+(?:[.,]\d+)?)\s*kg)?/imu';

    private function __construct(
        public string $exercise,
        public int $sets,
        public int $reps,
        public ?float $kg,
    ) {}

    /** @return list<self> */
    public static function allIn(string $answer): array
    {
        preg_match_all(self::LINE, $answer, $matches, PREG_SET_ORDER);

        return array_map(static fn (array $m): self => new self(
            exercise: trim($m['name'], " \t.,;-"),
            sets: (int) $m['sets'],
            reps: (int) $m['reps'],
            kg: ($m['kg'] ?? '') === '' ? null : (float) str_replace(',', '.', $m['kg']),
        ), $matches);
    }

    public function words(): string
    {
        return sprintf('%s %dx%d%s', $this->exercise, $this->sets, $this->reps, $this->kg === null ? '' : ' @ '.self::kg($this->kg));
    }

    public static function kg(float $kg): string
    {
        return rtrim(rtrim(number_format($kg, 1, '.', ''), '0'), '.').' kg';
    }
}
