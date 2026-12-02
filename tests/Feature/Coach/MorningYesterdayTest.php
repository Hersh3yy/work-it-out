<?php

declare(strict_types=1);

use App\Actions\Coach\SendDailyCoaching;
use App\Channels\Telegram\TelegramChannel;
use App\Coach\Rules\MorningOpensWithYesterday;
use App\Coach\YesterdayLine;
use Tests\Fakes\FakeChatChannel;
use Tests\Fakes\FakeCoachAdvisor;

/*
 * The morning message opens with what was logged yesterday, said by plain
 * code. Medium wrote "Yesterday's plan was not logged" on mornings after a
 * logged session while the readiness line said "trained" that day.
 */

const CLAIMS_YESTERDAY_WAS_NOT_LOGGED = "Yesterday's plan was not logged, so we change it.\nTuesday: pull, lighter.\nWarm-up: 5 min row.\n1. Dumbbell Row 3x8 @ 30 kg (yesterday you squatted)";

it('opens with the squat logged yesterday and never sends the claim that it was not logged', function (): void {
    $this->travelTo(now()->next('Tuesday')->setTime(8, 0));
    $user = linkedUser();
    trainedDaysAgo($user, 1, lift('Squat', 80.0, 5, 5));
    $coach = fakeCoach(new FakeCoachAdvisor(CLAIMS_YESTERDAY_WAS_NOT_LOGGED));
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    $message = app(SendDailyCoaching::class)->handle($user);

    expect($message)->toStartWith("Yesterday: Squat 5x5 @ 80 kg.\nTuesday: pull, lighter.")
        ->not->toContain('not logged')
        ->toContain('1. Dumbbell Row 3x8 @ 30 kg (yesterday you squatted)')
        ->and($channel->sent[0]['text'])->toBe($message)
        ->and($coach->calls[0]['question'])->toContain('do not say yourself whether yesterday was logged, planned or skipped');
});

it('says nothing was logged yesterday when nothing was, and leaves today and the day before out', function (): void {
    $user = linkedUser();
    trainedDaysAgo($user, 0, lift('Bench Press', 80.0, 3, 5));
    trainedDaysAgo($user, 2, lift('Deadlift', 120.0, 1, 5));

    expect(app(YesterdayLine::class)->for($user))->toBe(YesterdayLine::NOTHING);
});

it('cuts every sentence about yesterday or about what was logged, and keeps the rest of the line', function (): void {
    $yesterday = now()->subDay()->format('l');
    $answer = "Push day. You missed the rows. The last session was heavy.\n{$yesterday} went well. Fresh legs today.\nYou didn't log it, so here it is again.";

    expect(new MorningOpensWithYesterday(YesterdayLine::NOTHING)->apply($answer))
        ->toBe(YesterdayLine::NOTHING."\nPush day.\nFresh legs today.");
});
