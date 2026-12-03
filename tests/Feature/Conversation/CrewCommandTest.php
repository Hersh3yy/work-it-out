<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\Telegram\TelegramChannel;
use App\Conversation\Commands\CrewCommand;
use App\Models\ChannelIdentity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Fakes\FakeChatChannel;

function crewUser(): array
{
    $user = User::factory()->create(['current_weight_kg' => 100]);
    ChannelIdentity::create(['user_id' => $user->id, 'provider' => 'telegram', 'external_id' => '4242']);
    test()->travelTo(CarbonImmutable::parse('2026-11-30')->setTime(19, 0));
    app(RecordSmartLog::class)->handle($user, 'squats', workoutFacts([lift('Squat', 100.0, 5, 5)]));
    test()->travelTo(CarbonImmutable::parse('2026-12-02')->setTime(9, 0));
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    return [$user, $channel];
}

it('sends the roster as a picture with a plain line', function (): void {
    [$user, $channel] = crewUser();

    $line = app(CrewCommand::class)->reply($user);

    expect($line)->toStartWith('Your movements, each with its level')
        ->and($channel->pictures[0]['caption'])->toBe('Your crew')
        ->and(getimagesizefromstring($channel->pictures[0]['png'])['mime'])->toBe('image/png');
});

it('sends one member\'s card with its best, the next rung and the next step', function (): void {
    [$user, $channel] = crewUser();

    $line = app(CrewCommand::class)->reply($user, 'Squat');

    expect($line)->toBe(implode("\n", [
        'Best: Squat, about 116.7 kg for one rep',
        'That is 1.17 x body weight; the standard is 1.25 x',
        'Level 10 at about 125 kg for one rep, for example 5 reps at 107.5 kg',
        'Next step from your log: Squat 5x5 @ 102.5 kg',
    ]))->and($channel->pictures[0]['caption'])->toBe('Squat');
});

it('says how to measure a member that has no measure yet', function (): void {
    [$user] = crewUser();

    expect(app(CrewCommand::class)->reply($user, 'hinge'))->toStartWith('No measure yet: log a deadlift with its sets and kg.')
        ->and(app(CrewCommand::class)->reply($user, 'hold'))->toContain('Level 1 at a 12 second hold');
});

it('shows the whole crew for a name it does not know', function (): void {
    [$user, $channel] = crewUser();

    expect(app(CrewCommand::class)->reply($user, 'carry'))->toBe('The crew is squat, hinge, push, pull, run and hold. Here is all of it.')
        ->and($channel->pictures[0]['caption'])->toBe('Your crew');
});
