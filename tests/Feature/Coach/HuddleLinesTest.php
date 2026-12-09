<?php

declare(strict_types=1);

use App\Actions\Coach\SendDailyCoaching;
use App\Actions\SmartLog\RecordSmartLog;
use App\Coach\HuddleLines;
use App\Conversation\Commands\FocusCommand;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Fakes\FakeCoachAdvisor;

function huddleUser(): User
{
    $user = User::factory()->create(['current_weight_kg' => 100]);
    test()->travelTo(CarbonImmutable::parse('2026-12-07 19:00'));
    app(RecordSmartLog::class)->handle($user, 'x', workoutFacts([lift('Bench Press', 80.0, 5, 5), ['exercise_name' => 'Run', 'distance_meters' => 1000, 'duration_seconds' => 405]], ['logged_on' => '2026-12-07']));
    test()->travelTo(CarbonImmutable::parse('2026-12-08 19:00'));
    app(RecordSmartLog::class)->handle($user, 'x', workoutFacts([lift('Squat', 80.0, 5, 5)], ['logged_on' => '2026-12-08']));
    test()->travelTo(CarbonImmutable::parse('2026-12-10 08:00'));

    return $user;
}

it('writes the three coach lines from the numbers, in plain words', function (): void {
    [$surge, $shen, $latika] = HuddleLines::for(huddleUser());

    expect($surge)->toBe('Lt. Surge: Push is fresh. Next: Bench Press 5x5 @ 82.5 kg.')
        ->and($shen)->toBe('Shen: Last run 1 km in 6:45 on Mon 7 Dec; the legs are nearly fresh.')
        ->and($latika)->toBe('Latika: Lower back, hip, knee still recovering; keep them light today.');
});

it('says which coach leads the week', function (): void {
    $user = huddleUser();
    app(FocusCommand::class)->reply($user, 'endurance');

    expect(HuddleLines::for($user)[1])->toEndWith('This week leads with me.');
});

it('tells the model what the last undone morning session was', function (): void {
    $user = huddleUser();
    $user->coachTurns()->create(['question' => 'Morning', 'answer' => "Wednesday.\n1. Cable Row 4x10 @ 54.5 kg\n2. Preacher Curl 5x5 @ 30 kg", 'kind' => 'daily', 'depth' => 'plan', 'created_at' => now()->subDay()]);
    $coach = fakeCoach(new FakeCoachAdvisor("Thursday: legs.\n1. Squat 5x5 @ 82.5 kg"));

    app(SendDailyCoaching::class)->handle($user);

    expect($coach->calls[0]['question'])->toContain('Your last morning session was not done: Cable Row, Preacher Curl. Do not send it again');
});

it('shows the model the coach lines so the session agrees with them', function (): void {
    $user = huddleUser();
    $coach = fakeCoach(new FakeCoachAdvisor("Thursday: pull.\n1. Cable Row 4x10 @ 54.5 kg"));

    app(SendDailyCoaching::class)->handle($user);

    expect($coach->calls[0]['question'])->toContain('the session must agree with them')
        ->toContain('Lt. Surge: Push is fresh. Next: Bench Press 5x5 @ 82.5 kg.');
});
