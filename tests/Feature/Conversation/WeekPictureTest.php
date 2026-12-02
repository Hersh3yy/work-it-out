<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\Telegram\TelegramChannel;
use App\Conversation\Commands\WeekCommand;
use App\Models\ChannelIdentity;
use App\Models\User;
use App\Visuals\WeekPicture;
use Tests\Fakes\FakeChatChannel;

function weekUser(): User
{
    $user = User::factory()->create();
    ChannelIdentity::create(['user_id' => $user->id, 'provider' => 'telegram', 'external_id' => '4242']);

    return $user;
}

it('sends the week as a picture and answers with one line', function (): void {
    $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
    $user = weekUser();
    app(RecordSmartLog::class)->handle($user, 'squats', workoutFacts([lift('Squat', 80.0, 5, 5)]));
    $channel = new FakeChatChannel;
    app()->instance(TelegramChannel::class, $channel);

    $line = app(WeekCommand::class)->reply($user);

    expect($line)->toBe('This week: 1 session, 2,000 kg.')
        ->and($channel->pictures)->toHaveCount(1)
        ->and($channel->pictures[0])->toMatchArray(['chat_id' => '4242', 'caption' => 'Your week'])
        ->and(getimagesizefromstring($channel->pictures[0]['png']))->toMatchArray([0 => 1080, 'mime' => 'image/png']);
});

it('grows the picture with the sessions and draws an empty week too', function (): void {
    $this->travelTo(now()->startOfWeek()->addDays(4)->setTime(12, 0));
    $user = weekUser();
    $empty = getimagesizefromstring(WeekPicture::for($user));

    foreach ([4, 3, 2, 1] as $daysAgo) {
        app(RecordSmartLog::class)->handle($user, 'lifts', workoutFacts([lift('Squat'), lift('Bench Press'), lift('Row'), lift('Curl')], ['logged_on' => today()->subDays($daysAgo)->toDateString()]));
    }
    $full = getimagesizefromstring(WeekPicture::for($user));

    expect($empty[1])->toBe(340 + 110 + 536 + 120)
        ->and($full[1])->toBe(340 + 4 * (118 + 3 * 32) + 536 + 120);
});

it('still answers with the line when Telegram refuses the picture', function (): void {
    $user = weekUser();
    app()->instance(TelegramChannel::class, (new FakeChatChannel)->down('4242'));

    expect(app(WeekCommand::class)->reply($user))->toBe('This week: 0 sessions, 0 kg.');
});

it('lists /week in the menu', function (): void {
    expect(collect(config('conversation.commands'))->contains(WeekCommand::class))->toBeTrue();
});
