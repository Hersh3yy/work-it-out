<?php

declare(strict_types=1);

namespace App\Visuals;

use App\Fitness\QualitySheet;
use App\Models\User;
use App\Profile\WeekVolume;
use Carbon\CarbonImmutable;

/**
 * The /week picture: this week's sessions with the kilograms of each and
 * its biggest exercises, then how ready each of the six qualities is today,
 * coloured by the coach whose energy it is. Every number is the app's own
 * (WeekVolume, QualitySheet); nothing here asks a model.
 */
final readonly class WeekPicture
{
    private const int WIDTH = 1080;

    private const int HEADER = 340;

    private const int SESSION = 118;

    private const int EXERCISE_LINE = 32;

    private const int READINESS = 104 + 6 * 72;

    private const int FOOTER = 120;

    private const int MARGIN = 72;

    private const int SESSIONS = 4;

    private const int EXERCISES = 3;

    private const array ENERGY_COLOUR = ['lift' => Canvas::CORAL, 'last' => Canvas::TEAL, 'heal' => Canvas::SAGE];

    private const array QUALITY_NAME = ['power' => 'Explosive power'];

    public static function for(User $user): string
    {
        $volume = WeekVolume::for($user);
        $shown = array_slice($volume['sessions'], -self::SESSIONS);
        $canvas = new Canvas(self::WIDTH, self::heightFor($shown));
        $width = self::WIDTH - 2 * self::MARGIN;

        $y = self::header($canvas, $volume);
        $y = self::sessions($canvas, $shown, $y, $width);
        self::readiness($canvas, QualitySheet::for($user)->toArray(), $y, $width);
        $canvas->text(self::MARGIN, $canvas->height - 48, 'Feetness · from your own logs, no AI', 18, Canvas::MUTED);

        return $canvas->png();
    }

    /** @param  array{total_kg: float, sessions: list<array<string, mixed>>}  $volume */
    private static function header(Canvas $canvas, array $volume): int
    {
        $monday = CarbonImmutable::now()->startOfWeek();
        $canvas->text(self::MARGIN, 130, 'Your week', 44, Canvas::PAPER, bold: true);
        $canvas->text(self::WIDTH - self::MARGIN, 130, $monday->format('j M').' to '.$monday->endOfWeek()->format('j M'), 22, Canvas::MIST, alignRight: true);
        $sessions = count($volume['sessions']);
        $canvas->text(self::MARGIN, 230, self::kg($volume['total_kg']), 56, Canvas::CORAL, bold: true);
        $canvas->text(self::MARGIN, 280, sprintf('lifted in %d %s', $sessions, $sessions === 1 ? 'session' : 'sessions'), 22, Canvas::MIST);

        return self::HEADER;
    }

    /** @param  list<array{date: string, total_kg: float, exercises: list<array{name: string, volume_kg: float}>}>  $sessions */
    private static function sessions(Canvas $canvas, array $sessions, int $y, int $width): int
    {
        if ($sessions === []) {
            $canvas->text(self::MARGIN, $y + 40, 'No session logged this week yet.', 24, Canvas::MIST);

            return $y + 110;
        }

        $heaviest = max(1.0, ...array_column($sessions, 'total_kg'));

        foreach ($sessions as $session) {
            $canvas->text(self::MARGIN, $y + 30, CarbonImmutable::parse($session['date'])->format('D j M'), 26, Canvas::PAPER, bold: true);
            $canvas->text(self::WIDTH - self::MARGIN, $y + 30, self::kg($session['total_kg']), 26, Canvas::CORAL, alignRight: true);
            $canvas->bar(self::MARGIN, $y + 46, $width, 12, $session['total_kg'] / $heaviest, Canvas::CORAL);
            $y += self::SESSION - 22;

            foreach (self::biggest($session['exercises']) as $exercise) {
                $canvas->text(self::MARGIN, $y, $exercise['name'], 20, Canvas::MIST);
                $canvas->text(self::WIDTH - self::MARGIN, $y, $exercise['volume_kg'] > 0 ? self::kg($exercise['volume_kg']) : '–', 20, Canvas::MIST, alignRight: true);
                $y += self::EXERCISE_LINE;
            }

            $y += 22;
        }

        return $y;
    }

    /** @param  list<array{energy: string, quality: string, level: int, readiness: int}>  $qualities */
    private static function readiness(Canvas $canvas, array $qualities, int $y, int $width): void
    {
        $canvas->line(self::MARGIN, $y, $width);
        $canvas->text(self::MARGIN, $y + 56, 'Ready today', 30, Canvas::PAPER, bold: true);
        $y += 104;

        foreach ($qualities as $quality) {
            $name = self::QUALITY_NAME[$quality['quality']] ?? ucfirst($quality['quality']);
            $canvas->text(self::MARGIN, $y, $name, 22, Canvas::PAPER);
            $canvas->text(self::WIDTH - self::MARGIN, $y, sprintf('%d · level %d', $quality['readiness'], $quality['level']), 20, Canvas::MIST, alignRight: true);
            $canvas->bar(self::MARGIN, $y + 14, $width, 10, $quality['readiness'] / 100, self::ENERGY_COLOUR[$quality['energy']] ?? Canvas::MIST);
            $y += 72;
        }
    }

    /** @param  list<array{exercises: list<array<string, mixed>>}>  $sessions */
    private static function heightFor(array $sessions): int
    {
        $rows = $sessions === [] ? 110 : array_sum(array_map(
            static fn (array $session): int => self::SESSION + self::EXERCISE_LINE * min(self::EXERCISES, count($session['exercises'])),
            $sessions,
        ));

        return self::HEADER + $rows + self::READINESS + self::FOOTER;
    }

    /**
     * @param  list<array{name: string, volume_kg: float}>  $exercises
     * @return list<array{name: string, volume_kg: float}>
     */
    private static function biggest(array $exercises): array
    {
        usort($exercises, static fn (array $a, array $b): int => $b['volume_kg'] <=> $a['volume_kg']);

        return array_slice($exercises, 0, self::EXERCISES);
    }

    private static function kg(float $kg): string
    {
        return number_format($kg, 0, '.', ',').' kg';
    }
}
