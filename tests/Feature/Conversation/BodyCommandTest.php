<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\Telegram\TelegramChannel;
use App\Conversation\Commands\BodyCommand;
use App\Models\ChannelIdentity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Fakes\FakeChatChannel;

it('sends the muscle groups as a picture and names the most and least worked', function (): void {
    $user = User::factory()->create();
    ChannelIdentity::create(['user_id' => $user->id, 'provider' => 'telegram', 'external_id' => '4242']);
    test()->travelTo(CarbonImmutable::parse('2026-12-08 19:00'));
    app(RecordSmartLog::class)->handle($user, 'x', workoutFacts([lift('Lat Pulldown', 55.0, 5, 10), lift('Bench Press', 80.0, 3, 5)]));
    test()->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    $line = app(BodyCommand::class)->reply($user);

    expect($line)->toBe('Most work this week: back. Nothing yet for legs, core.')
        ->and($channel->pictures[0]['caption'])->toBe('Your body this week')
        ->and(getimagesizefromstring($channel->pictures[0]['png'])['mime'])->toBe('image/png');
});

it('says so when there were no hard sets this week', function (): void {
    expect(app(BodyCommand::class)->reply(User::factory()->create()))->toBe('No hard sets in the last 7 days yet.');
});
