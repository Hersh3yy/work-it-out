<?php

declare(strict_types=1);

namespace App\Visuals;

use Carbon\CarbonImmutable;

/**
 * The crew in pictures, in game words (Hiren, 3 Dec: game words in the
 * pictures, plain words in the chat): the roster as six cards with today on
 * top, and one member's card with its record and the next rung. Until the
 * creative session gives names and art, a member is a round token with its
 * first letter in its coach's colour.
 */
final readonly class CrewPicture
{
    private const int WIDTH = 1080;

    private const int MARGIN = 60;

    private const int GAP = 30;

    private const int CARD = 300;

    private const array ENERGY_COLOUR = ['lift' => Canvas::CORAL, 'last' => Canvas::TEAL, 'heal' => Canvas::SAGE];

    /** @param  list<array{member: string, label: string, energy: string, level: int, power: float|null, hp: int, last_trained_on: string|null}>  $crew */
    public static function roster(array $crew, ?string $focus = null): string
    {
        $rows = (int) ceil(count($crew) / 2);
        $canvas = new Canvas(self::WIDTH, 300 + $rows * (self::CARD + self::GAP) + 100);
        $canvas->text(self::MARGIN, 110, 'Your crew', 44, Canvas::PAPER, bold: true);
        $canvas->text(self::MARGIN, 160, self::today($crew), 22, Canvas::MIST);

        if ($focus !== null) {
            $canvas->text(self::WIDTH - self::MARGIN, 110, $focus, 22, Canvas::AMBER, bold: true, alignRight: true);
        }
        $width = (int) ((self::WIDTH - 2 * self::MARGIN - self::GAP) / 2);

        foreach ($crew as $i => $member) {
            self::card($canvas, $member, self::MARGIN + ($i % 2) * ($width + self::GAP), 220 + intdiv($i, 2) * (self::CARD + self::GAP), $width);
        }

        $canvas->text(self::MARGIN, $canvas->height - 44, 'Feetness · level only goes up, HP is today · from your own logs, no AI', 18, Canvas::MUTED);

        return $canvas->png();
    }

    /** @param  array{member: string, label: string, energy: string, level: int, power: float|null, hp: int, last_trained_on: string|null}  $member */
    public static function card(Canvas $canvas, array $member, int $x, int $y, int $width): void
    {
        $colour = self::ENERGY_COLOUR[$member['energy']] ?? Canvas::MIST;
        $canvas->box($x, $y, $width, self::CARD);
        $canvas->box($x, $y, 8, self::CARD, $colour);
        self::token($canvas, $member, $x + 76, $y + 76, 96, $colour);
        $canvas->text($x + 144, $y + 70, $member['label'], 30, Canvas::PAPER, bold: true);
        $canvas->text($x + 144, $y + 110, 'Level '.$member['level'], 24, $colour, bold: true);
        $canvas->text($x + 28, $y + 178, 'HP', 20, Canvas::MIST);
        $canvas->text($x + $width - 24, $y + 178, (string) $member['hp'], 20, Canvas::MIST, alignRight: true);
        $canvas->bar($x + 28, $y + 190, $width - 52, 12, $member['hp'] / 100, $colour);
        $canvas->text($x + 28, $y + 236, 'Power', 20, Canvas::MIST);
        $canvas->text($x + $width - 24, $y + 236, $member['power'] === null ? 'not measured' : (int) round($member['power'] * 100).'%', 20, Canvas::MIST, alignRight: true);
        $canvas->bar($x + 28, $y + 248, $width - 52, 12, (float) ($member['power'] ?? 0.0), Canvas::PAPER);
        $canvas->text($x + 28, $y + 288, self::trained($member['last_trained_on']), 18, Canvas::MUTED);
    }

    /**
     * One member at full width: the card, then lines that say its record, the next rung and the next step.
     *
     * @param  array{member: string, label: string, energy: string, level: int, power: float|null, hp: int, last_trained_on: string|null, best: array<string, float|int|string|null>|null}  $member
     * @param  list<string>  $lines
     */
    public static function member(array $member, array $lines): string
    {
        $canvas = new Canvas(self::WIDTH, 220 + self::CARD + 80 + count($lines) * 48 + 120);
        $canvas->text(self::MARGIN, 110, $member['label'], 44, Canvas::PAPER, bold: true);
        $canvas->text(self::MARGIN, 160, 'One of your crew', 22, Canvas::MIST);
        self::card($canvas, $member, self::MARGIN, 200, self::WIDTH - 2 * self::MARGIN);
        $y = 200 + self::CARD + 80;

        foreach ($lines as $line) {
            $canvas->text(self::MARGIN, $y, $line, 24, Canvas::PAPER);
            $y += 48;
        }

        $canvas->text(self::MARGIN, $canvas->height - 44, 'Feetness · level only goes up, HP is today · from your own logs, no AI', 18, Canvas::MUTED);

        return $canvas->png();
    }

    /**
     * A member's level-up: the old and new level, the card, and what the next one takes.
     *
     * @param  array{member: string, label: string, energy: string, level: int, power: float|null, hp: int, last_trained_on: string|null}  $member
     * @param  list<string>  $lines
     */
    public static function promotion(array $member, int $from, array $lines): string
    {
        $colour = self::ENERGY_COLOUR[$member['energy']] ?? Canvas::MIST;
        $canvas = new Canvas(self::WIDTH, 260 + self::CARD + 80 + count($lines) * 48 + 120);
        $canvas->text(self::MARGIN, 110, 'Level up', 52, $colour, bold: true);
        $canvas->text(self::MARGIN, 170, sprintf('%s reached level %d (was %d)', $member['label'], $member['level'], $from), 28, Canvas::PAPER);
        self::card($canvas, $member, self::MARGIN, 230, self::WIDTH - 2 * self::MARGIN);
        $y = 230 + self::CARD + 80;

        foreach ($lines as $line) {
            $canvas->text(self::MARGIN, $y, $line, 24, Canvas::PAPER);
            $y += 48;
        }

        $canvas->text(self::MARGIN, $canvas->height - 44, 'Feetness · earned with your own training, no AI', 18, Canvas::MUTED);

        return $canvas->png();
    }

    /** @param  array{label: string}  $member */
    private static function token(Canvas $canvas, array $member, int $x, int $y, int $diameter, string $colour): void
    {
        $canvas->circle($x, $y, $diameter, $colour);
        $letter = mb_substr($member['label'], 0, 1);
        $canvas->text($x - (int) ($canvas->textWidth($letter, 40, true) / 2), $y + 16, $letter, 40, Canvas::INK, bold: true);
    }

    /** @param  list<array{label: string, hp: int}>  $crew */
    private static function today(array $crew): string
    {
        $ready = array_column(array_filter($crew, static fn (array $m): bool => $m['hp'] >= 100), 'label');
        $lighter = array_column(array_filter($crew, static fn (array $m): bool => $m['hp'] >= 70 && $m['hp'] < 100), 'label');
        $resting = array_column(array_filter($crew, static fn (array $m): bool => $m['hp'] < 70), 'label');

        return 'Today: '.implode(' · ', array_filter([
            $ready === [] ? null : implode(', ', $ready).' ready',
            $lighter === [] ? null : implode(', ', $lighter).' go lighter',
            $resting === [] ? null : implode(', ', $resting).' resting',
        ]));
    }

    private static function trained(?string $day): string
    {
        return $day === null ? 'not trained in the last 8 weeks' : 'trained '.CarbonImmutable::parse($day)->format('D j M');
    }
}
