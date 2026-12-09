<?php

declare(strict_types=1);

use App\Channels\Telegram\TelegramChannel;
use App\Conversation\Commands\FocusCommand;
use App\Models\ChannelIdentity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Tests\Fakes\FakeChatChannel;

it('sends the chronicle and the ask for next week to everyone who gets the morning message', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 19:00'));
    $getsMornings = User::factory()->create(['daily_coaching_hour' => 8]);
    ChannelIdentity::create(['user_id' => $getsMornings->id, 'provider' => 'telegram', 'external_id' => '4242']);
    $turnedOff = User::factory()->create(['daily_coaching_hour' => null]);
    ChannelIdentity::create(['user_id' => $turnedOff->id, 'provider' => 'telegram', 'external_id' => '5151']);
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    $this->artisan('coach:chronicle')->expectsOutput('Sent 1 chronicle(s).')->assertSuccessful();

    expect($channel->pictures)->toHaveCount(1)
        ->and($channel->pictures[0]['chat_id'])->toBe('4242')
        ->and($channel->sent[0]['text'])->toEndWith(FocusCommand::ASK);
});

it('sends nothing when the Sunday chronicle is switched off', function (): void {
    config(['coach.chronicle.sunday_enabled' => false]);
    $user = User::factory()->create(['daily_coaching_hour' => 8]);
    ChannelIdentity::create(['user_id' => $user->id, 'provider' => 'telegram', 'external_id' => '4242']);
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    $this->artisan('coach:chronicle')->assertSuccessful();

    expect($channel->pictures)->toBe([]);
});

it('runs on Sunday evening', function (): void {
    $event = collect(app(Schedule::class)->events())->first(fn ($e): bool => str_contains((string) $e->command, 'coach:chronicle'));

    expect($event?->expression)->toBe('0 19 * * 0');
});

it('gives the coach more of the history: 15 logs and 8 exchanges', function (): void {
    expect(config('coach.context.recent_logs'))->toBe(15)
        ->and(config('coach.context.turns'))->toBe(8);
});
