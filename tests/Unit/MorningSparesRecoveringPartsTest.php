<?php

declare(strict_types=1);

use App\Coach\Rules\MorningSparesRecoveringParts;
use App\Enums\BodyArea;

it('takes out an exercise that loads a recovering part and renumbers the rest', function (): void {
    $answer = "Thursday: upper body.\nWarm-up: cat-camel 2x8.\n1. Overhead Press 6x8 @ 42.5 kg\n2. Leg Raises 4x14\n3. Squat 5x5 @ 82.5 kg";

    expect(new MorningSparesRecoveringParts([BodyArea::Shoulder])->apply($answer))
        ->toBe("Thursday: upper body.\nWarm-up: cat-camel 2x8.\n1. Leg Raises 4x14\n2. Squat 5x5 @ 82.5 kg");
});

it('turns the session into a walk when everything in it is recovering', function (): void {
    $answer = "Thursday.\n1. Overhead Press 6x8 @ 42.5 kg";

    expect(new MorningSparesRecoveringParts([BodyArea::Shoulder, BodyArea::Elbow])->apply($answer))
        ->toBe("Thursday.\n".MorningSparesRecoveringParts::WALK);
});

it('leaves a rest day alone', function (): void {
    expect(new MorningSparesRecoveringParts([BodyArea::Shoulder])->apply("Sunday: rest.\nFlat walk 20 min."))->toBe("Sunday: rest.\nFlat walk 20 min.");
});
