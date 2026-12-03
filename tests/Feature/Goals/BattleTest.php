<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\Telegram\TelegramChannel;
use App\Conversation\Commands\GoalsCommand;
use App\Fitness\Member;
use App\Goals\Battle;
use App\Goals\GoalKind;
use App\Models\ChannelIdentity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Fakes\FakeChatChannel;

function battleUser(): User
{
    return User::factory()->create(['current_weight_kg' => 100]);
}

function trainedFor(User $user, string $day, array $exercises): void
{
    test()->travelTo(CarbonImmutable::parse($day)->setTime(19, 0));
    app(RecordSmartLog::class)->handle($user, 'x', workoutFacts($exercises, ['logged_on' => $day]));
}

it('calls on the members a goal needs', function (GoalKind $kind, string $words, array $members): void {
    $goal = battleUser()->goals()->create(['kind' => $kind, 'name' => $words, 'description' => $words, 'target_on' => '2027-03-01']);

    expect(Battle::demanded($goal))->toBe($members);
})->with([
    [GoalKind::Event, 'rave', [Member::Run, Member::Hold]],
    [GoalKind::Distance, '5k', [Member::Run]],
    [GoalKind::Lift, 'squat 100 kg', [Member::Squat]],
    [GoalKind::Lift, 'bench 100 kg', [Member::Push]],
    [GoalKind::Lift, '10 pull-ups', [Member::Pull]],
]);

it('shows a battle ahead with its days, phase and how prepared each member is', function (): void {
    $user = battleUser();
    trainedFor($user, '2026-12-01', [lift('Squat', 100.0, 5, 5)]);
    $goal = $user->goals()->create(['kind' => GoalKind::Lift, 'name' => 'squat', 'description' => 'squat 100 kg by Christmas', 'target_on' => '2026-12-24']);

    $battle = Battle::of($goal);

    expect($battle->daysLeft)->toBe(23)
        ->and($battle->phase?->value)->toBe('build')
        ->and($battle->verdict)->toBeNull()
        ->and($battle->members[0])->toMatchArray(['member' => 'squat', 'level' => 9, 'preparedness' => 'close']);
});

it('gives a test its verdict from the number in the goal\'s words', function (): void {
    $user = battleUser();
    $won = $user->goals()->create(['kind' => GoalKind::Lift, 'name' => 'squat', 'description' => 'squat 100 kg', 'target_on' => '2026-12-05']);
    $lost = $user->goals()->create(['kind' => GoalKind::Distance, 'name' => '5k', 'description' => 'run a 5k', 'target_on' => '2026-12-05']);
    trainedFor($user, '2026-12-03', [lift('Squat', 100.0, 3, 3), ['exercise_name' => 'Run', 'distance_meters' => 3200, 'duration_seconds' => 1200]]);
    test()->travelTo(CarbonImmutable::parse('2026-12-07 09:00'));

    expect(Battle::of($won)->verdict)->toBe('Won: squat, 100 kg on the bar (the goal was 100 kg).')
        ->and(Battle::of($lost)->verdict)->toBe('Not yet: 5k, longest 3.2 km in its last week (the goal was 5 km).');
});

it('counts a result logged on the battle\'s own day', function (): void {
    $user = battleUser();
    $goal = $user->goals()->create(['kind' => GoalKind::Lift, 'name' => 'bench', 'description' => 'bench 80 kg', 'target_on' => '2026-12-03']);
    trainedFor($user, '2026-12-03', [lift('Bench Press', 82.5, 5, 5)]);
    test()->travelTo(CarbonImmutable::parse('2026-12-04 09:00'));

    expect(Battle::of($goal)->verdict)->toBe('Won: bench, 82.5 kg on the bar (the goal was 80 kg).');
});

it('gives an event the way each member arrived', function (): void {
    $user = battleUser();
    $rave = $user->goals()->create(['kind' => GoalKind::Event, 'name' => 'rave', 'description' => 'rave', 'target_on' => '2026-12-05']);
    trainedFor($user, '2026-12-04', [['exercise_name' => 'Run', 'distance_meters' => 5000, 'duration_seconds' => 1800]]);
    test()->travelTo(CarbonImmutable::parse('2026-12-06 09:00'));

    expect(Battle::of($rave)->verdict)->toBe('Rave: you arrived with Run tired (HP 40), Hold fresh (HP 100).');
});

it('sends the battles as a picture with /goals', function (): void {
    $user = battleUser();
    ChannelIdentity::create(['user_id' => $user->id, 'provider' => 'telegram', 'external_id' => '4242']);
    $user->goals()->create(['kind' => GoalKind::Event, 'name' => 'rave', 'description' => 'rave', 'target_on' => now()->addDays(10)->toDateString()]);
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    app(GoalsCommand::class)->reply($user);

    expect($channel->pictures[0]['caption'])->toBe('Your battles')
        ->and(getimagesizefromstring($channel->pictures[0]['png'])['mime'])->toBe('image/png');
});
