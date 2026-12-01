<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Coach\Review\PlanReview;
use App\Enums\CoachTurnKind;
use App\Models\User;

function logLifts(User $user, array $lifts): void
{
    app(RecordSmartLog::class)->handle($user, 'lifts', workoutFacts($lifts));
}

function morningPlan(User $user, string $answer): void
{
    $user->coachTurns()->create(['question' => 'Morning message', 'answer' => $answer, 'kind' => CoachTurnKind::Daily, 'depth' => 'plan']);
}

it('reviews a morning plan against what was known before it and what was logged after it', function (): void {
    $this->travelTo(now()->setDate(2026, 11, 23)->setTime(19, 0));
    $user = User::factory()->create();
    $user->limitations()->create(['body_area' => 'lower_back', 'note' => 'strained', 'started_on' => today()->subDays(20)]);
    logLifts($user, [lift('Bench Press', 80.0, 5, 5), lift('Dumbbell Row', 36.0, 5, 5)]);

    $this->travelTo(now()->setDate(2026, 11, 24)->setTime(8, 0));
    morningPlan($user, "Tuesday. Yesterday's plan was not logged, so today is a training day. Nearest goal: 40 kg curls.\nWarm-up: walk.\n1. Bench Press 5x5 @ 80 kg\n2. Seated Cable Row 3x10 @ 30 kg\n3. Dumbbell Row 5x5 @ 30 kg\nHow does the lower back feel today?");

    $this->travelTo(now()->setTime(18, 0));
    logLifts($user, [lift('Bench Press', 82.5, 5, 5)]);

    [$row] = PlanReview::since($user, now()->subDays(2));

    expect($row['kind'])->toBe('daily')
        ->and($row['plan'])->toBe(['Bench Press 5x5 @ 80 kg', 'Seated Cable Row 3x10 @ 30 kg', 'Dumbbell Row 5x5 @ 30 kg'])
        ->and($row['done'])->toBe(['done at 82.5 kg', 'not logged', 'not logged'])
        ->and($row['findings']['reads yesterday right'])->toContain('Bench Press, Dumbbell Row was logged')
        ->and($row['findings']['load from their numbers'])->toBe('Seated Cable Row 3x10 @ 30 kg: never logged; Dumbbell Row 5x5 @ 30 kg: below the last 36 kg of Dumbbell Row on 23 Nov')
        ->and($row['findings']['steps up when earned'])->toBe('Bench Press 5x5 @ 80 kg: same as 23 Nov, completed')
        ->and($row['findings']['spares the limitation'])->toContain('Dumbbell Row loads the lower back')
        ->and($row['findings']['goal on file'])->toContain('Nearest goal: 40 kg curls');
});

it('passes a plan that reads the day right, steps up and names no goal', function (): void {
    $this->travelTo(now()->setDate(2026, 11, 23)->setTime(19, 0));
    $user = User::factory()->create();
    logLifts($user, [lift('Bench Press', 80.0, 5, 5)]);

    $this->travelTo(now()->setDate(2026, 11, 24)->setTime(8, 0));
    morningPlan($user, "Yesterday: Bench Press 5x5 @ 80 kg.\nTuesday. Push day.\nWarm-up: band pull-apart.\n1. Bench Press 5x5 @ 82.5 kg");

    [$row] = PlanReview::since($user, now()->subDays(2));

    expect($row['findings'])->toBe([]);
});

it('asks the morning not to repeat the question the one before it ended with', function (): void {
    $this->travelTo(now()->setDate(2026, 11, 24)->setTime(8, 0));
    $user = User::factory()->create();
    morningPlan($user, "Rest day.\nHow does the lower back feel today?");
    $this->travelTo(now()->addDay());
    morningPlan($user, "Rest day.\nHow does the lower back feel today?");

    $rows = PlanReview::since($user, now()->subDays(3));

    expect($rows[0]['findings'])->toBe([])
        ->and($rows[1]['findings'])->toBe(['asks something new' => 'repeats "How does the lower back feel today?"']);
});

it('prints the review and a tally per check', function (): void {
    $user = User::factory()->create(['email' => 'review@example.test']);
    morningPlan($user, "Rest day.\nNearest goal: a 5k.");

    $this->artisan('coach:review', ['email' => 'review@example.test'])
        ->expectsOutputToContain('x goal on file')
        ->expectsTable(['Check', 'Plans that failed it'], [
            ['reads yesterday right', '0 of 1'], ['load from their numbers', '0 of 1'], ['steps up when earned', '0 of 1'],
            ['spares the limitation', '0 of 1'], ['asks something new', '0 of 1'], ['goal on file', '1 of 1'],
        ])
        ->assertSuccessful();
});
