<?php

declare(strict_types=1);

namespace App\Visuals;

use Carbon\CarbonImmutable;

/**
 * The /lift picture: one lift's estimated one-rep max per training day over
 * the last weeks, as a curve on a grid, with the kg the member's next level
 * takes as an amber line when the lift has a standard, and the lift book's
 * next step underneath.
 */
final readonly class LiftPicture
{
    private const int WIDTH = 1080;

    private const int HEIGHT = 980;

    private const int MARGIN = 60;

    private const int CHART_TOP = 250;

    private const int CHART_HEIGHT = 480;

    private const int GRID_LINES = 4;

    /**
     * @param  list<array{day: CarbonImmutable, kg: float}>  $curve
     */
    public static function of(string $lift, array $curve, int $days, ?float $nextLevelKg, ?string $nextLevelName, ?string $nextStep): string
    {
        $canvas = new Canvas(self::WIDTH, self::HEIGHT);
        $now = $curve === [] ? null : $curve[count($curve) - 1]['kg'];
        $best = $curve === [] ? null : max(array_column($curve, 'kg'));

        $canvas->text(self::MARGIN, 100, $lift, 52, Canvas::PAPER, bold: true);
        $canvas->text(self::MARGIN, 160, $now === null ? 'No sets with a load in the last '.$days.' days.' : sprintf('Estimated max about %s kg, best %s kg in %d days', self::kg($now), self::kg((float) $best), $days), 28, Canvas::MIST);

        if ($curve !== []) {
            self::chart($canvas, $curve, $nextLevelKg, $nextLevelName);
        }

        $canvas->text(self::MARGIN, self::CHART_TOP + self::CHART_HEIGHT + 110, $nextStep === null ? '' : 'Next step from your log: '.$nextStep, 28, Canvas::PAPER);
        $canvas->text(self::MARGIN, self::HEIGHT - 50, 'Estimated with the Epley formula from sets of up to 10 reps; not a tested max.', 20, Canvas::MUTED);

        return $canvas->png();
    }

    /**
     * @param  list<array{day: CarbonImmutable, kg: float}>  $curve
     */
    private static function chart(Canvas $canvas, array $curve, ?float $nextLevelKg, ?string $nextLevelName): void
    {
        $values = [...array_column($curve, 'kg'), ...($nextLevelKg === null ? [] : [$nextLevelKg])];
        $low = floor((min($values) - 5) / 5) * 5;
        $high = ceil((max($values) + 5) / 5) * 5;
        $width = self::WIDTH - 2 * self::MARGIN - 80;
        $left = self::MARGIN + 80;
        $y = static fn (float $kg): int => (int) round(self::CHART_TOP + self::CHART_HEIGHT - ($kg - $low) / max(1.0, $high - $low) * self::CHART_HEIGHT);
        $first = $curve[0]['day'];
        $span = max(1, (int) $first->diffInDays($curve[count($curve) - 1]['day']));
        $x = static fn (CarbonImmutable $day): int => count($curve) === 1 ? $left + intdiv($width, 2) : (int) round($left + $first->diffInDays($day) / $span * $width);

        foreach (range(0, self::GRID_LINES) as $step) {
            $kg = $low + ($high - $low) * $step / self::GRID_LINES;
            $canvas->line($left, $y($kg), $width);
            $canvas->text(self::MARGIN, $y($kg) + 8, self::kg($kg), 20, Canvas::MUTED);
        }

        if ($nextLevelKg !== null) {
            $canvas->segment($left, $y($nextLevelKg), $left + $width, $y($nextLevelKg), Canvas::AMBER, 3);
            $canvas->text($left + $width, $y($nextLevelKg) - 12, sprintf('%s at %s kg', $nextLevelName, self::kg($nextLevelKg)), 22, Canvas::AMBER, alignRight: true);
        }

        foreach ($curve as $i => $point) {
            if ($i > 0) {
                $canvas->segment($x($curve[$i - 1]['day']), $y($curve[$i - 1]['kg']), $x($point['day']), $y($point['kg']), Canvas::CORAL);
            }

            $canvas->circle($x($point['day']), $y($point['kg']), 18, Canvas::CORAL);
        }

        $canvas->text($left, self::CHART_TOP + self::CHART_HEIGHT + 45, $first->format('j M'), 20, Canvas::MUTED);
        $canvas->text($left + $width, self::CHART_TOP + self::CHART_HEIGHT + 45, $curve[count($curve) - 1]['day']->format('j M'), 20, Canvas::MUTED, alignRight: true);
    }

    private static function kg(float $kg): string
    {
        return rtrim(rtrim(number_format($kg, 1, '.', ''), '0'), '.');
    }
}
