<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Fitness\Crew;
use App\Models\User;
use Carbon\CarbonImmutable;

function crewMember(array $crew, string $member): array
{
    return collect($crew)->firstWhere('member', $member);
}

function loggedAt(User $user, CarbonImmutable $day, array $exercises): void
{
    test()->travelTo($day->setTime(19, 0));
    app(RecordSmartLog::class)->handle($user, 'lifts', workoutFacts($exercises, ['logged_on' => $day->toDateString()]));
}

it('has the six members of the starting roster with their coach energy', function (): void {
    $crew = Crew::for(User::factory()->create(['current_weight_kg' => 100]));

    expect(array_column($crew, 'member'))->toBe(['squat', 'hinge', 'push', 'pull', 'run', 'hold'])
        ->and(array_column($crew, 'energy'))->toBe(['lift', 'lift', 'lift', 'lift', 'last', 'last'])
        ->and(array_column($crew, 'level'))->toBe([0, 0, 0, 0, 0, 0]);
});

it('measures the squat member by its own lift and levels it in tenths of the standard', function (): void {
    $user = User::factory()->create(['current_weight_kg' => 100]);
    loggedAt($user, CarbonImmutable::parse('2026-12-01'), [lift('Squat', 100.0, 5, 5), lift('Bench Press', 80.0, 5, 5)]);

    $crew = Crew::for($user);
    $squat = crewMember($crew, 'squat');

    // Epley 100 x (1 + 5/30) = 116.7 kg, 1.17 x body weight against the 1.25 standard: power 0.93, level 9.
    expect($squat['power'])->toBe(0.93)
        ->and($squat['level'])->toBe(9)
        ->and($squat['best']['exercise'])->toBe('Squat')
        ->and(crewMember($crew, 'push')['level'])->toBe(9)
        ->and(crewMember($crew, 'hinge')['power'])->toBeNull();
});

it('keeps the level after a break while the power falls away', function (): void {
    $user = User::factory()->create(['current_weight_kg' => 100]);
    loggedAt($user, CarbonImmutable::parse('2026-09-01'), [lift('Squat', 100.0, 5, 5)]);
    test()->travelTo(CarbonImmutable::parse('2026-12-01')->setTime(9, 0));

    $squat = crewMember(Crew::for($user), 'squat');

    expect($squat['power'])->toBeNull()
        ->and($squat['level'])->toBe(9);
});

it('tires the hinge the day after a squat through the shared hip and lower back', function (): void {
    $user = User::factory()->create(['current_weight_kg' => 100]);
    loggedAt($user, CarbonImmutable::parse('2026-11-30'), [lift('Squat', 80.0, 5, 5)]);
    test()->travelTo(CarbonImmutable::parse('2026-12-01')->setTime(9, 0));

    $crew = Crew::for($user);

    expect(crewMember($crew, 'hinge')['hp'])->toBe(40)
        ->and(crewMember($crew, 'squat')['hp'])->toBe(40)
        ->and(crewMember($crew, 'push')['hp'])->toBe(100)
        ->and(crewMember($crew, 'squat')['last_trained_on'])->toBe('2026-11-30');
});

it('does not count an hour of yoga as a one-hour hold', function (): void {
    $user = User::factory()->create(['current_weight_kg' => 100]);
    loggedAt($user, CarbonImmutable::parse('2026-12-05'), [['exercise_name' => 'Vinyasa Yoga', 'duration_seconds' => 3600], ['exercise_name' => 'Plank', 'duration_seconds' => 40]]);

    expect(crewMember(Crew::for($user), 'hold')['best']['longest_hold_seconds'])->toBe(40);
});
