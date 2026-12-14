<?php

declare(strict_types=1);

namespace App\Visuals;

use GdImage;
use RuntimeException;

/**
 * A picture drawn with GD in the app's colours and the bundled Roboto
 * (resources/fonts), so a chart needs no outside service and no font on
 * the server. Coordinates in pixels; text y is the baseline.
 */
final class Canvas
{
    public const string INK = '#15191C';

    public const string INK_SOFT = '#1F252A';

    public const string LINE = '#2E3740';

    public const string PAPER = '#F5F2EA';

    public const string MIST = '#B9C0C4';

    public const string MUTED = '#7C8790';

    public const string CORAL = '#E8622C';

    public const string TEAL = '#5CC2B9';

    public const string SAGE = '#A9C79A';

    public const string AMBER = '#E9B84A';

    private GdImage $image;

    /** @var array<string, int> */
    private array $colours = [];

    public function __construct(public readonly int $width, public readonly int $height, string $background = self::INK)
    {
        $image = imagecreatetruecolor($width, $height);

        if ($image === false) {
            throw new RuntimeException('GD could not create the picture.');
        }

        $this->image = $image;
        imagefilledrectangle($this->image, 0, 0, $width, $height, $this->colour($background));
    }

    public function text(int $x, int $y, string $text, int $size, string $colour = self::PAPER, bool $bold = false, bool $alignRight = false): void
    {
        $font = self::font($bold);
        $left = $alignRight ? $x - $this->textWidth($text, $size, $bold) : $x;
        imagettftext($this->image, $size, 0, $left, $y, $this->colour($colour), $font, $text);
    }

    public function textWidth(string $text, int $size, bool $bold = false): int
    {
        $box = imagettfbbox($size, 0, self::font($bold), $text);

        return $box === false ? 0 : $box[2] - $box[0];
    }

    /** A track the full width, filled from the left by $fraction (0 to 1). */
    public function bar(int $x, int $y, int $width, int $height, float $fraction, string $fill, string $track = self::LINE): void
    {
        imagefilledrectangle($this->image, $x, $y, $x + $width, $y + $height, $this->colour($track));
        $filled = (int) round($width * max(0.0, min(1.0, $fraction)));

        if ($filled > 0) {
            imagefilledrectangle($this->image, $x, $y, $x + $filled, $y + $height, $this->colour($fill));
        }
    }

    public function circle(int $centreX, int $centreY, int $diameter, string $colour): void
    {
        imagefilledellipse($this->image, $centreX, $centreY, $diameter, $diameter, $this->colour($colour));
    }

    public function box(int $x, int $y, int $width, int $height, string $colour = self::INK_SOFT): void
    {
        imagefilledrectangle($this->image, $x, $y, $x + $width, $y + $height, $this->colour($colour));
    }

    public function line(int $x, int $y, int $width, string $colour = self::LINE): void
    {
        imagefilledrectangle($this->image, $x, $y, $x + $width, $y + 1, $this->colour($colour));
    }

    /** A straight stroke between two points, for a curve drawn point to point. */
    public function segment(int $fromX, int $fromY, int $toX, int $toY, string $colour, int $thickness = 4): void
    {
        imagesetthickness($this->image, $thickness);
        imageline($this->image, $fromX, $fromY, $toX, $toY, $this->colour($colour));
        imagesetthickness($this->image, 1);
    }

    public function outline(int $x, int $y, int $width, int $height, string $colour, int $thickness = 4): void
    {
        imagesetthickness($this->image, $thickness);
        imagerectangle($this->image, $x, $y, $x + $width, $y + $height, $this->colour($colour));
        imagesetthickness($this->image, 1);
    }

    /** A colour between two, t from 0 (the first) to 1 (the second). */
    public static function mix(string $from, string $to, float $t): string
    {
        $t = max(0.0, min(1.0, $t));
        $channel = static fn (int $i): int => (int) round(hexdec(substr($from, $i, 2)) + (hexdec(substr($to, $i, 2)) - hexdec(substr($from, $i, 2))) * $t);

        return sprintf('#%02X%02X%02X', $channel(1), $channel(3), $channel(5));
    }

    public function png(): string
    {
        ob_start();
        imagepng($this->image);

        return (string) ob_get_clean();
    }

    private function colour(string $hex): int
    {
        return $this->colours[$hex] ??= (int) imagecolorallocate($this->image, (int) hexdec(substr($hex, 1, 2)), (int) hexdec(substr($hex, 3, 2)), (int) hexdec(substr($hex, 5, 2)));
    }

    private static function font(bool $bold): string
    {
        return resource_path('fonts/'.($bold ? 'Roboto-Medium.ttf' : 'Roboto-Regular.ttf'));
    }
}
