<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Coach\CoachContext;
use App\Coach\LiftBook;
use App\Models\User;

function logged(User $user, array $exercises, int $daysAgo = 1): void
{
    app(RecordSmartLog::class)->handle($user, 'lifts', workoutFacts($exercises, ['logged_on' => today()->subDays($daysAgo)->toDateString()]));
}

function sets(string $name, array $rows, array $extra = []): array
{
    return [...['exercise_name' => $name, 'sets' => count($rows), 'reps' => $rows[0][0], 'weight_kg' => $rows[0][1],
        'set_list' => array_map(static fn (array $r): array => ['reps' => $r[0], 'weight_kg' => $r[1]], $rows)], ...$extra];
}

it('steps a completed lift up and keeps an unfinished one at its load', function (): void {
    $user = User::factory()->create();
    logged($user, [
        sets('Bench Press', [[5, 80.0], [5, 80.0], [5, 80.0], [5, 80.0], [5, 80.0]]),
        sets('Lat Pulldown', [[10, 59.0], [10, 59.0], [10, 59.0], [8, 59.0], [7, 59.0]]),
        sets('Dumbbell Row', [[5, 34.0], [5, 34.0], [5, 34.0]]),
    ]);

    $book = collect(LiftBook::for($user))->keyBy('lift');

    expect($book['Bench Press'])->toMatchArray(['completed' => true, 'next' => '5x5 @ 82.5 kg', 'on' => today()->subDay()->toDateString()])
        ->and($book['Lat Pulldown'])->toMatchArray(['completed' => false, 'next' => '5x10 @ 59 kg'])
        ->and($book['Dumbbell Row']['next'])->toBe('3x5 @ 36 kg');
});

it('counts only the work sets, gives less help on an assisted lift and two reps without a load', function (): void {
    $user = User::factory()->create();
    logged($user, [
        sets('Supine Press', [[8, 40.0], [8, 80.0], [8, 80.0], [8, 80.0]]),
        sets('Assisted Pull Up', [[6, 40.0], [6, 40.0], [6, 40.0]], ['assisted' => true]),
        ['exercise_name' => 'Leg Raises', 'sets' => 4, 'reps' => 12, 'bodyweight' => true],
    ]);

    $book = collect(LiftBook::for($user))->keyBy('lift');

    expect($book['Supine Press'])->toMatchArray(['completed' => true, 'next' => '4x8 @ 82.5 kg'])
        ->and($book['Assisted Pull Up']['next'])->toBe('3x6 @ 35 kg assist')
        ->and($book['Leg Raises']['next'])->toBe('4x14');
});

it('keeps the newest session of each lift, leaves out runs and old lifts, and reaches the coach', function (): void {
    $user = User::factory()->create();
    $this->travel(-90)->days();
    logged($user, [sets('Deadlift', [[5, 100.0]])], daysAgo: 0);
    $this->travelBack();
    logged($user, [sets('Squat', [[5, 70.0], [5, 70.0]])], daysAgo: 6);
    logged($user, [sets('Squat', [[5, 80.0], [5, 80.0]]), ['exercise_name' => 'Run', 'distance_meters' => 1000, 'duration_seconds' => 360]], daysAgo: 1);

    $book = CoachContext::for($user)->toArray()['lift_book'];

    expect($book)->toHaveCount(1)
        ->and($book[0])->toMatchArray(['lift' => 'Squat', 'next' => '2x5 @ 82.5 kg']);
});
