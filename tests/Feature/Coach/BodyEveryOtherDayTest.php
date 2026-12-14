<?php

declare(strict_types=1);

use App\Channels\Telegram\TelegramChannel;
use App\Models\ChannelIdentity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Tests\Fakes\FakeChatChannel;

function morningPerson(): User
{
    $user = User::factory()->create(['daily_coaching_hour' => 8]);
    ChannelIdentity::create(['user_id' => $user->id, 'provider' => 'telegram', 'external_id' => '4242']);
    $off = User::factory()->create(['daily_coaching_hour' => null]);
    ChannelIdentity::create(['user_id' => $off->id, 'provider' => 'telegram', 'external_id' => '5151']);

    return $user;
}

it('sends the body picture on every other day, to everyone who gets the morning message', function (): void {
    morningPerson();
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    foreach (['2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17'] as $day) {
        $this->travelTo(CarbonImmutable::parse($day.' 18:00'));
        $this->artisan('coach:body')->assertSuccessful();
    }

    expect($channel->pictures)->toHaveCount(2)
        ->and(array_unique(array_column($channel->pictures, 'chat_id')))->toBe(['4242'])
        ->and($channel->pictures[0]['caption'])->toBe('Your body this week')
        ->and($channel->sent[0]['text'])->toBe('No hard sets in the last 7 days yet.');
});

it('sends to one person now with --user, and nothing when switched off', function (): void {
    $user = morningPerson();
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    $this->artisan('coach:body', ['--user' => $user->email])->expectsOutput('Sent 1 body picture(s).')->assertSuccessful();
    config(['coach.body.every_days' => 0]);
    $this->artisan('coach:body')->assertSuccessful();

    expect($channel->pictures)->toHaveCount(1);
});

it('runs every evening at six and decides the day itself', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn ($e): bool => str_contains((string) $e->command, 'coach:body'));

    expect($event?->expression)->toBe('0 18 * * *');
});
