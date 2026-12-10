<?php

declare(strict_types=1);

namespace App\Visuals;

use App\Goals\Battle;
use App\Goals\WeekTarget;

/**
 * The battles as one picture, in game words: each dated goal with its days
 * left and phase, the crew members it demands with their level, HP and how
 * prepared they are, and the verdict once the date has passed.
 */
final readonly class BattlePicture
{
    private const int WIDTH = 1080;

    private const int MARGIN = 60;

    private const int MEMBER_ROW = 64;

    private const array ENERGY_COLOUR = ['lift' => Canvas::CORAL, 'last' => Canvas::TEAL, 'heal' => Canvas::SAGE];

    private const int WEEK_CARD = 190;

    /** @param  list<Battle>  $battles */
    public static function of(array $battles, ?WeekTarget $week = null): string
    {
        $height = 240 + ($week === null ? 0 : self::WEEK_CARD + 30) + array_sum(array_map(static fn (Battle $b): int => self::cardHeight($b) + 30, $battles)) + ($battles === [] ? 120 : 0) + 80;
        $canvas = new Canvas(self::WIDTH, $height);
        $canvas->text(self::MARGIN, 110, 'Your battles', 44, Canvas::PAPER, bold: true);
        $canvas->text(self::MARGIN, 160, 'A goal with a date, and the crew it calls on', 22, Canvas::MIST);
        $y = 210;

        if ($week !== null) {
            self::weekCard($canvas, $week, $y);
            $y += self::WEEK_CARD + 30;
        }

        if ($battles === []) {
            $canvas->text(self::MARGIN, $y + 50, 'No dated battle yet. Tell the bot a goal with a date.', 26, Canvas::MIST);
        }

        foreach ($battles as $battle) {
            self::card($canvas, $battle, $y);
            $y += self::cardHeight($battle) + 30;
        }

        $canvas->text(self::MARGIN, $canvas->height - 44, 'Feetness · from your own logs, no AI', 18, Canvas::MUTED);

        return $canvas->png();
    }

    private static function card(Canvas $canvas, Battle $battle, int $y): void
    {
        $width = self::WIDTH - 2 * self::MARGIN;
        $canvas->box(self::MARGIN, $y, $width, self::cardHeight($battle));
        $canvas->box(self::MARGIN, $y, 8, self::cardHeight($battle), Canvas::AMBER);
        $canvas->text(self::MARGIN + 32, $y + 56, ucfirst($battle->goal->name), 32, Canvas::PAPER, bold: true);
        $canvas->text(self::MARGIN + 32, $y + 96, self::when($battle), 22, Canvas::AMBER);
        $rowY = $y + 150;

        foreach ($battle->members as $member) {
            $colour = self::ENERGY_COLOUR[$member['energy']] ?? Canvas::MIST;
            $canvas->circle(self::MARGIN + 60, $rowY - 10, 40, $colour);
            $canvas->text(self::MARGIN + 52, $rowY, mb_substr($member['label'], 0, 1), 20, Canvas::INK, bold: true);
            $canvas->text(self::MARGIN + 96, $rowY, sprintf('%s · level %d · HP %d', $member['label'], $member['level'], $member['hp']), 24, Canvas::PAPER);
            $canvas->text(self::MARGIN + $width - 28, $rowY, $member['preparedness'], 22, $colour, alignRight: true);
            $rowY += self::MEMBER_ROW;
        }

        if ($battle->verdict !== null) {
            $canvas->text(self::MARGIN + 32, $rowY + 8, self::fit($battle->verdict), 22, str_starts_with($battle->verdict, 'Won') ? Canvas::AMBER : Canvas::MIST, bold: true);
        }
    }

    /** This week's battle: seven day marks, trained ones filled, and how many it takes. */
    private static function weekCard(Canvas $canvas, WeekTarget $week, int $y): void
    {
        $width = self::WIDTH - 2 * self::MARGIN;
        $colour = $week->won() ? Canvas::AMBER : Canvas::CORAL;
        $canvas->box(self::MARGIN, $y, $width, self::WEEK_CARD);
        $canvas->box(self::MARGIN, $y, 8, self::WEEK_CARD, $colour);
        $canvas->text(self::MARGIN + 32, $y + 56, 'This week', 32, Canvas::PAPER, bold: true);
        $canvas->text(self::MARGIN + $width - 28, $y + 56, sprintf('%d of %d days', $week->done(), $week->target), 26, $colour, bold: true, alignRight: true);
        $cell = (int) (($width - 64) / 7);

        foreach (range(0, 6) as $i) {
            $day = $week->monday->addDays($i);
            $trained = in_array($day->toDateString(), $week->trainedDays, true);
            $x = self::MARGIN + 32 + $i * $cell;
            $canvas->box($x, $y + 86, $cell - 16, 44, $trained ? $colour : Canvas::LINE);
            $canvas->text($x, $y + 164, $day->format('D'), 20, $day->isToday() ? Canvas::PAPER : Canvas::MUTED, bold: $day->isToday());
        }
    }

    private static function cardHeight(Battle $battle): int
    {
        return 130 + count($battle->members) * self::MEMBER_ROW + ($battle->verdict === null ? 0 : 60);
    }

    private static function when(Battle $battle): string
    {
        $date = $battle->goal->target_on?->format('D j M') ?? 'no date yet';

        return match (true) {
            $battle->verdict !== null => $date.' · closed',
            $battle->daysLeft === null => $date,
            $battle->daysLeft === 0 => $date.' · today',
            default => sprintf('%s · %d %s to go · %s', $date, $battle->daysLeft, $battle->daysLeft === 1 ? 'day' : 'days', $battle->phase?->value),
        };
    }

    private static function fit(string $text): string
    {
        return mb_strlen($text) > 72 ? mb_substr($text, 0, 71).'…' : $text;
    }
}
