<?php

declare(strict_types=1);

namespace App\Visuals;

/**
 * The /body picture: a front and a back figure in simple shapes, each muscle
 * group shaded by its score for the last week (MuscleScores: hard sets
 * against ten a week) with an amber outline where it is still recovering,
 * then one row per group with its sets, last week and where they came from.
 */
final readonly class BodyPicture
{
    private const int WIDTH = 1080;

    private const int MARGIN = 60;

    private const int RECOVERING_BELOW = 70;

    private const int ROW = 112;

    /** @var array<string, list<array{0: int, 1: int, 2: int, 3: int}>> group => rectangles (x, y, w, h) relative to a figure's left top */
    private const array FRONT = [
        'shoulders' => [[30, 110, 60, 50], [210, 110, 60, 50]],
        'chest' => [[95, 110, 110, 90]],
        'core' => [[105, 205, 90, 120]],
        'arms' => [[25, 165, 50, 170], [225, 165, 50, 170]],
        'legs' => [[95, 330, 52, 260], [153, 330, 52, 260]],
    ];

    /** @var array<string, list<array{0: int, 1: int, 2: int, 3: int}>> */
    private const array BACK = [
        'shoulders' => [[30, 110, 60, 50], [210, 110, 60, 50]],
        'back' => [[95, 110, 110, 215]],
        'arms' => [[25, 165, 50, 170], [225, 165, 50, 170]],
        'legs' => [[95, 330, 52, 260], [153, 330, 52, 260]],
    ];

    /** @param  list<array{group: string, label: string, score: int, sets: float, cardio_minutes: int|null, from: list<string>, last_week: int, readiness: int}>  $scores */
    public static function of(array $scores): string
    {
        $byGroup = array_column($scores, null, 'group');
        $canvas = new Canvas(self::WIDTH, 880 + count($scores) * self::ROW + 130);
        $canvas->text(self::MARGIN, 110, 'Your body this week', 44, Canvas::PAPER, bold: true);
        $canvas->text(self::MARGIN, 160, 'Hard sets per muscle group in the last 7 days', 22, Canvas::MIST);

        self::figure($canvas, 'Front', self::FRONT, $byGroup, 150, 200);
        self::figure($canvas, 'Back', self::BACK, $byGroup, 630, 200);

        $y = 860;

        foreach ($scores as $row) {
            self::row($canvas, $row, $y);
            $y += self::ROW;
        }

        $canvas->text(self::MARGIN, $canvas->height - 80, 'A set counts fully for the muscles it mainly works, half for helpers; 100 is 10 hard sets', 18, Canvas::MUTED);
        $canvas->text(self::MARGIN, $canvas->height - 50, 'a week (Schoenfeld 2017, Pelland 2024). Legs add cardio minutes against 150 (WHO 2020).', 18, Canvas::MUTED);

        return $canvas->png();
    }

    /**
     * @param  array<string, list<array{0: int, 1: int, 2: int, 3: int}>>  $shapes
     * @param  array<string, array<string, mixed>>  $byGroup
     */
    private static function figure(Canvas $canvas, string $title, array $shapes, array $byGroup, int $x, int $y): void
    {
        $canvas->text($x + 150 - (int) ($canvas->textWidth($title, 22) / 2), $y + 30, $title, 22, Canvas::MIST);
        $canvas->circle($x + 150, $y + 80, 60, Canvas::LINE);

        foreach ($shapes as $group => $rects) {
            $row = $byGroup[$group];

            foreach ($rects as [$rx, $ry, $w, $h]) {
                $canvas->box($x + $rx, $y + $ry, $w, $h, Canvas::mix(Canvas::LINE, Canvas::CORAL, $row['score'] / 100));

                if ($row['readiness'] < self::RECOVERING_BELOW) {
                    $canvas->outline($x + $rx, $y + $ry, $w, $h, Canvas::AMBER);
                }
            }
        }
    }

    /** @param  array{label: string, score: int, sets: float, cardio_minutes: int|null, from: list<string>, last_week: int, readiness: int}  $row */
    private static function row(Canvas $canvas, array $row, int $y): void
    {
        $width = self::WIDTH - 2 * self::MARGIN;
        $sets = rtrim(rtrim(number_format($row['sets'], 1, '.', ''), '0'), '.');
        $canvas->text(self::MARGIN, $y, $row['label'], 26, Canvas::PAPER, bold: true);
        $canvas->text(self::MARGIN + 200, $y, $sets.' of 10 sets'.($row['cardio_minutes'] === null ? '' : ', '.$row['cardio_minutes'].' cardio min'), 22, Canvas::MIST);
        $canvas->text(self::MARGIN + $width, $y, sprintf('%d · last week %d', $row['score'], $row['last_week']), 22, Canvas::MIST, alignRight: true);
        $canvas->bar(self::MARGIN, $y + 16, $width, 10, $row['score'] / 100, Canvas::CORAL);
        $canvas->text(self::MARGIN, $y + 52, $row['from'] === [] ? 'nothing this week' : 'from '.implode(', ', $row['from']).($row['readiness'] < self::RECOVERING_BELOW ? ' · still recovering' : ''), 18, $row['readiness'] < self::RECOVERING_BELOW ? Canvas::AMBER : Canvas::MUTED);
    }
}
