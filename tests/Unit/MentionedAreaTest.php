<?php

declare(strict_types=1);

use App\Enums\BodyArea;
use App\Limitations\MentionedArea;

it('keeps known areas once, never the main one, at most three', function (): void {
    $areas = MentionedArea::allIn([
        'body_area' => 'lower_back',
        'other_areas' => [
            ['body_area' => 'shoulder', 'note' => ' sore on the press '],
            ['body_area' => 'lower_back', 'note' => 'the main one again'],
            ['body_area' => 'shoulder', 'note' => 'twice'],
            ['body_area' => 'spleen', 'note' => 'not on the list'],
            'not an object',
            ['body_area' => 'knee'],
            ['body_area' => 'wrist', 'note' => 'a'],
            ['body_area' => 'ankle', 'note' => 'one too many'],
        ],
    ]);

    expect(array_map(static fn (MentionedArea $area): BodyArea => $area->area, $areas))->toBe([BodyArea::Shoulder, BodyArea::Knee, BodyArea::Wrist])
        ->and($areas[0]->note)->toBe('sore on the press')
        ->and($areas[1]->note)->toBe('');
});

it('finds none in facts without other areas', function (): void {
    expect(MentionedArea::allIn(['body_area' => 'knee']))->toBe([])
        ->and(MentionedArea::allIn(['body_area' => 'knee', 'other_areas' => 'shoulder']))->toBe([]);
});
