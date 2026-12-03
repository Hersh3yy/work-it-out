<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\SendPicture;
use App\Channels\Telegram\TelegramChannel;
use App\Jobs\AnnouncePromotions;
use App\Models\ChannelIdentity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Tests\Fakes\FakeChatChannel;

function promotedUser(): array
{
    $user = User::factory()->create(['current_weight_kg' => 100]);
    ChannelIdentity::create(['user_id' => $user->id, 'provider' => 'telegram', 'external_id' => '4242']);
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);
    test()->travelTo(CarbonImmutable::parse('2026-12-01')->setTime(19, 0));

    return [$user, $channel];
}

it('queues the check a few seconds after every saved log', function (): void {
    config(['fitness.promotions_enabled' => true]);
    Queue::fake();
    [$user] = promotedUser();

    app(RecordSmartLog::class)->handle($user, 'squats', workoutFacts([lift('Squat', 80.0, 5, 5)]));

    Queue::assertPushed(AnnouncePromotions::class, fn (AnnouncePromotions $job): bool => $job->delay !== null);
});

it('remembers the levels the first time and announces nothing', function (): void {
    [$user, $channel] = promotedUser();
    app(RecordSmartLog::class)->handle($user, 'squats', workoutFacts([lift('Squat', 80.0, 5, 5)]));

    (new AnnouncePromotions($user))->handle(app(SendPicture::class));

    expect($channel->pictures)->toBe([])
        ->and($user->fresh()->crew_levels['squat'])->toBe(7);
});

it('sends one level-up card when a log raises a member, and none when run again', function (): void {
    [$user, $channel] = promotedUser();
    $user->forceFill(['crew_levels' => ['squat' => 6, 'hinge' => 0, 'push' => 0, 'pull' => 0, 'run' => 0, 'hold' => 0]])->save();
    app(RecordSmartLog::class)->handle($user, 'squats', workoutFacts([lift('Squat', 100.0, 5, 5)]));

    (new AnnouncePromotions($user->fresh()))->handle(app(SendPicture::class));
    (new AnnouncePromotions($user->fresh()))->handle(app(SendPicture::class));

    expect($channel->pictures)->toHaveCount(1)
        ->and($channel->pictures[0]['caption'])->toBe('Squat reached level 9')
        ->and($user->fresh()->crew_levels['squat'])->toBe(9);
});
