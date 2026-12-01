<?php

declare(strict_types=1);

use App\Interpretation\EntryCorrection;

it('reads the restated time and distance', function (string $text, array $values): void {
    expect(EntryCorrection::from($text)->values)->toBe($values);
})->with([
    ['the run was 5 minutes 3 seconds, 570 metres', ['duration_seconds' => 303, 'distance_meters' => 570]],
    ['No, it took 25:40 for 5k', ['duration_seconds' => 1540, 'distance_meters' => 5000]],
    ['my row was 2 km in 8 min', ['duration_seconds' => 480, 'distance_meters' => 2000]],
    ['the bike ride took 1:02:30.', ['duration_seconds' => 3750]],
    ['that was 2,5 km', ['distance_meters' => 2500]],
]);

it('is no correction without a pointer back or with anything but times and distances', function (string $text): void {
    expect(EntryCorrection::from($text))->toBeNull();
})->with([
    'a new log' => ['run 5k in 25 min'],
    'a number without a unit' => ['the bench was 80'],
    'a weight' => ['the squat was 100 kg'],
    'a feeling after it' => ['the run was 25 min, felt heavy'],
    'two distances' => ['it was 5k and 3k'],
    'no numbers' => ['the run was great'],
]);

it('knows which exercise it is about', function (string $text, string $exercise, bool $about): void {
    expect(EntryCorrection::from($text)->isAbout($exercise))->toBe($about);
})->with([
    ['the run was 25 min', 'Run', true],
    ['my running was 25 min', 'Run', true],
    ['it was 25 min', 'Rowing Machine', true],
    ['the row was 25 min', 'Run', false],
]);
