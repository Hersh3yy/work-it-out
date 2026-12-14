<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\ReplyComposer;
use App\Channels\Telegram\TelegramChannel;
use App\Conversation\Commands\LiftCommand;
use App\Fitness\Measures\EstimatedMax;
use App\Models\ChannelIdentity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Fakes\FakeChatChannel;

function squatter(): User
{
    $user = User::factory()->create(['crew_levels' => ['squat' => 8]]);
    ChannelIdentity::create(['user_id' => $user->id, 'provider' => 'telegram', 'external_id' => '4242']);
    $user->bodyWeightLogs()->create(['weight_kg' => 100.0, 'logged_at' => '2026-12-01 08:00']);
    test()->travelTo(CarbonImmutable::parse('2026-12-02 19:00'));
    app(RecordSmartLog::class)->handle($user, 'x', workoutFacts([lift('Squat', 80.0, 5, 5)]));
    test()->travelTo(CarbonImmutable::parse('2026-12-09 19:00'));
    app(RecordSmartLog::class)->handle($user, 'x', workoutFacts([lift('Squat', 82.5, 5, 5), lift('Tricep Pulldown', 22.0, 4, 10)]));
    test()->travelTo(CarbonImmutable::parse('2026-12-14 12:00'));

    return $user;
}

it('sends the squat curve and says the estimated max and what the next level takes', function (): void {
    $user = squatter();
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    $line = app(LiftCommand::class)->reply($user, 'squat');

    expect($line)->toBe('Squat: about 96.3 kg estimated max now. Squat level 9 at about 112.5 kg.')
        ->and($channel->pictures[0]['caption'])->toBe('Squat: estimated max')
        ->and(getimagesizefromstring($channel->pictures[0]['png'])['mime'])->toBe('image/png')
        ->and(array_map(static fn (array $p): float => $p['kg'], EstimatedMax::curve($user, 'Squat', 56)))->toBe([93.3, 96.3]);
});

it('asks which lift and names the recent ones when none is given or found', function (): void {
    $user = squatter();

    expect(app(LiftCommand::class)->reply($user))->toBe(LiftCommand::WHICH.' Lately: squat, tricep pulldown.')
        ->and(app(LiftCommand::class)->reply($user, 'deadlift'))->toBe(LiftCommand::WHICH.' Lately: squat, tricep pulldown.');
});

it('has no next level for a lift without a standard', function (): void {
    $user = squatter();
    app()->instance(TelegramChannel::class, new FakeChatChannel);

    expect(app(LiftCommand::class)->reply($user, 'tricep'))->toBe('Tricep Pulldown: about 29.3 kg estimated max now.');
});

it('finds the plain lift before a variation with more words', function (): void {
    $user = User::factory()->create();
    test()->travelTo(CarbonImmutable::parse('2026-12-01 19:00'));
    app(RecordSmartLog::class)->handle($user, 'x', workoutFacts([lift('Bench Press', 80.0, 5, 5)]));
    app(RecordSmartLog::class)->handle($user, 'y', workoutFacts([lift('Bench Press', 80.0, 5, 5)]));
    test()->travelTo(CarbonImmutable::parse('2026-12-02 19:00'));
    app(RecordSmartLog::class)->handle($user, 'z', workoutFacts([lift('Wide Grip Bench Press', 70.0, 5, 5)]));

    expect(EstimatedMax::liftNamed($user, 'bench'))->toBe('Bench Press')
        ->and(EstimatedMax::liftNamed($user, 'wide grip'))->toBe('Wide Grip Bench Press');
});

it('says a new estimated best on the receipt, never for the first log of a lift', function (): void {
    $user = squatter();
    $composer = app(ReplyComposer::class);

    $first = $composer->receipt(app(RecordSmartLog::class)->handle($user, 'x', workoutFacts([lift('Deadlift', 100.0, 3, 5)])));
    $same = $composer->receipt(app(RecordSmartLog::class)->handle($user, 'y', workoutFacts([lift('Squat', 80.0, 5, 5)])));
    $better = $composer->receipt(app(RecordSmartLog::class)->handle($user, 'z', workoutFacts([lift('Squat', 85.0, 5, 5)])));

    expect($first)->not->toContain('New best')
        ->and($same)->not->toContain('New best')
        ->and($better)->toContain('New best: Squat, estimated max about 99.2 kg (was 96.3).');
});
