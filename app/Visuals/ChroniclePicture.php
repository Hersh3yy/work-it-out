<?php

declare(strict_types=1);

namespace App\Visuals;

use App\Profile\WeekChronicle;
use Carbon\CarbonImmutable;

/**
 * The Sunday chronicle as a picture: the week's seven days as a row of
 * marks with what each held, the lifts that beat their best, the levels
 * gained and the battles that closed. Plain numbers from WeekChronicle.
 */
final readonly class ChroniclePicture
{
    private const int WIDTH = 1080;

    private const int MARGIN = 72;

    private const int ROW = 46;

    private const array QUALITY_NAME = ['power' => 'Explosive power'];

    public static function of(WeekChronicle $week): string
    {
        $items = [...self::recordLines($week), ...self::levelLines($week), ...self::battleLines($week)];
        $canvas = new Canvas(self::WIDTH, 300 + 7 * self::ROW + 120 + max(1, count($items)) * self::ROW + 140);

        $canvas->text(self::MARGIN, 120, 'The week\'s chronicle', 44, Canvas::PAPER, bold: true);
        $canvas->text(self::MARGIN, 172, $week->monday->format('j M').' to '.$week->monday->endOfWeek()->format('j M').' · '.self::sessions($week->sessions()), 24, Canvas::MIST);

        $y = self::days($canvas, $week, 250);
        $canvas->line(self::MARGIN, $y, self::WIDTH - 2 * self::MARGIN);
        $canvas->text(self::MARGIN, $y + 62, 'What the week earned', 30, Canvas::PAPER, bold: true);
        $y += 120;

        foreach ($items === [] ? [['No new best, level or battle this week. The work still counts.', Canvas::MIST]] : $items as [$text, $colour]) {
            $canvas->text(self::MARGIN, $y, $text, 24, $colour);
            $y += self::ROW;
        }

        $canvas->text(self::MARGIN, $canvas->height - 48, 'Feetness · from your own logs, no AI', 18, Canvas::MUTED);

        return $canvas->png();
    }

    private static function days(Canvas $canvas, WeekChronicle $week, int $y): int
    {
        foreach ($week->days as $day) {
            $trained = $day['trained'] !== [];
            $canvas->bar(self::MARGIN, $y - 22, 22, 22, $trained ? 1.0 : 0.0, Canvas::CORAL);
            $canvas->text(self::MARGIN + 44, $y, CarbonImmutable::parse($day['day'])->format('D'), 24, $trained ? Canvas::PAPER : Canvas::MUTED, bold: $trained);
            $canvas->text(self::MARGIN + 130, $y, $trained ? self::shorten(implode(', ', $day['trained'])) : 'rest', 22, $trained ? Canvas::MIST : Canvas::MUTED);
            $y += self::ROW;
        }

        return $y + 24;
    }

    /** @return list<array{0: string, 1: string}> */
    private static function recordLines(WeekChronicle $week): array
    {
        return array_map(static fn (array $r): array => [sprintf('New best: %s %s kg (was %s)', $r['lift'], self::number($r['kg']), self::number($r['before'])), Canvas::CORAL], $week->records);
    }

    /** @return list<array{0: string, 1: string}> */
    private static function levelLines(WeekChronicle $week): array
    {
        return array_map(static fn (array $l): array => [sprintf('%s level %d to %d', self::QUALITY_NAME[$l['quality']] ?? ucfirst($l['quality']), $l['from'], $l['to']), Canvas::TEAL], $week->levels);
    }

    /** @return list<array{0: string, 1: string}> */
    private static function battleLines(WeekChronicle $week): array
    {
        return array_map(static fn (string $battle): array => ['Battle closed: '.$battle, Canvas::SAGE], $week->battles);
    }

    private static function sessions(int $count): string
    {
        return $count.' '.($count === 1 ? 'day' : 'days').' trained';
    }

    private static function shorten(string $text): string
    {
        return mb_strlen($text) > 52 ? mb_substr($text, 0, 51).'…' : $text;
    }

    private static function number(float $kg): string
    {
        return rtrim(rtrim(number_format($kg, 1, '.', ''), '0'), '.');
    }
}
