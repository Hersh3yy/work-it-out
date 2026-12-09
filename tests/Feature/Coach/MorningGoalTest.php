<?php

declare(strict_types=1);

use App\Actions\Coach\SendDailyCoaching;
use App\Channels\Telegram\TelegramChannel;
use App\Fitness\QualitySheet;
use App\Goals\GoalFacts;
use App\Goals\GoalKind;
use Tests\Fakes\FakeChatChannel;
use Tests\Fakes\FakeCoachAdvisor;

/*
 * A goal in the morning message comes from the goals table only. Medium
 * wrote "Nearest goal: 40 kg x3 preacher curls next week" every day from
 * the profile notes while the goals table was empty.
 */

const NAMES_A_GOAL_FROM_THE_NOTES = "Wednesday: arms. Nearest goal: 40 kg x3 preacher curls next week.\nWarm-up: 5 min bike.\n1. Preacher Curl 3x8 @ 35 kg (toward the 40 kg goal)\n2. Hammer Curl 3x10 @ 14 kg";

beforeEach(function (): void {
    app()->instance(TelegramChannel::class, new FakeChatChannel);
});

it('names no goal when the goals table is empty, whatever the model wrote', function (): void {
    $this->travelTo(now()->next('Wednesday')->setTime(8, 0));
    $user = linkedUser();
    $coach = fakeCoach(new FakeCoachAdvisor(NAMES_A_GOAL_FROM_THE_NOTES));

    $message = app(SendDailyCoaching::class)->handle($user);

    expect($user->goals()->count())->toBe(0)
        ->and($message)->not->toContain('goal')
        ->toContain("Wednesday: arms.\n")
        ->toContain("Warm-up: 5 min bike.\n1. Preacher Curl 3x8 @ 35 kg\n2. Hammer Curl 3x10 @ 14 kg")
        ->and($coach->calls[0]['question'])->toContain('No goal on file: name no goal')
        ->not->toContain('Nearest goal');
});

it('puts the app\'s goal line where the model named a goal of its own', function (): void {
    $this->travelTo(now()->next('Wednesday')->setTime(8, 0));
    $user = linkedUser();
    $user->goals()->create(['kind' => GoalKind::Event, 'name' => 'rave', 'description' => 'rave in three weeks', 'target_on' => today()->addDays(21)->toDateString()]);
    $goalLine = (string) GoalFacts::for($user, QualitySheet::for($user)->power)->nearestLine();
    $coach = fakeCoach(new FakeCoachAdvisor(NAMES_A_GOAL_FROM_THE_NOTES));

    $message = app(SendDailyCoaching::class)->handle($user);

    expect($goalLine)->toStartWith('Nearest goal: rave on')
        ->and($message)->toContain("Wednesday: arms.\n")
        ->toContain("{$goalLine}\nWarm-up: 5 min bike.\n1. Preacher Curl 3x8 @ 35 kg\n")
        ->not->toContain('preacher curls next week')
        ->and(substr_count($message, 'Nearest goal'))->toBe(1)
        ->and($coach->calls[0]['question'])->toContain($goalLine);
});
