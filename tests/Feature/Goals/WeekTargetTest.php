<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Goals\WeekTarget;
use App\Models\User;
use Carbon\CarbonImmutable;

function trainedDay(User $user, string $day): void
{
    test()->travelTo(CarbonImmutable::parse($day)->setTime(19, 0));
    app(RecordSmartLog::class)->handle($user, 'x', workoutFacts([lift('Squat', 80.0, 5, 5)], ['logged_on' => $day]));
}

it('counts the training days of the week against the person\'s own target', function (): void {
    $user = User::factory()->create(['training_days_per_week' => 3]);
    trainedDay($user, '2026-12-07');
    trainedDay($user, '2026-12-07');
    trainedDay($user, '2026-12-09');
    test()->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));

    $week = WeekTarget::for($user);

    expect($week->done())->toBe(2)
        ->and($week->trainedDays)->toBe(['2026-12-07', '2026-12-09'])
        ->and($week->verdict())->toBe('This week: 2 of 3 training days, 4 days left.');
});

it('is won the day the target is reached and lost when the week ends short', function (): void {
    $user = User::factory()->create(['training_days_per_week' => 2]);
    trainedDay($user, '2026-12-07');
    trainedDay($user, '2026-12-08');

    expect(WeekTarget::for($user)->verdict())->toBe('Weekly battle won: 2 of 2 training days.');

    test()->travelTo(CarbonImmutable::parse('2026-12-15 09:00'));

    expect(WeekTarget::for($user, CarbonImmutable::parse('2026-12-14'))->verdict())->toBe('This week: 0 of 2 training days, 6 days left.')
        ->and(WeekTarget::for($user, CarbonImmutable::parse('2026-11-30'))->verdict())->toBe('Weekly battle lost: 0 of 2 training days. A new one starts Monday.');
});

it('falls back to the WHO minimum of two days without a target of their own', function (): void {
    expect(WeekTarget::for(User::factory()->create(['training_days_per_week' => 0]))->target)->toBe(WeekTarget::WHO_MINIMUM_DAYS);
});
