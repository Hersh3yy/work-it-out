<?php

declare(strict_types=1);

use App\Channels\HandleInboundMessage;
use App\Coach\AnswerDepth;
use App\Coach\Rules\PlanHasItsSkeleton;
use App\Enums\MessageKind;
use Illuminate\Support\Facades\Log;
use Tests\Fakes\FakeCoachAdvisor;

/*
 * A session plan has a shape: what today is for, a warm-up, numbered
 * exercises with sets x reps and kg, one ask. Plain code counts the lines
 * and logs a miss (ClickUp 123kjkdqm61: two plans without the first line
 * or the warm-up).
 */

const GOOD_PLAN = "Tuesday is for the pull you said you wanted, with the back still tender.\nWarm-up: 5 min incline walk.\n1. Chest-supported row 4x10 @ 36 kg (your dumbbell row was clean at 36)\n2. Lat Pulldown 4x8 @ 62.5 kg\n3. Leg Curl 3x10 @ 41 kg\nHow did the back feel after the rows?";

it('lets a plan with its skeleton through without a word in the log', function (): void {
    Log::spy();

    expect(new PlanHasItsSkeleton()->apply(GOOD_PLAN))->toBe(GOOD_PLAN);
    Log::shouldNotHaveReceived('notice');
});

it('logs what a plan is missing and sends it anyway', function (): void {
    Log::spy();
    $plan = "1. Seated Cable Row 3x10 @ 30 kg\n2. Preacher Curl 4x3 @ 37 kg\n3. Incline treadmill walk 8 min\nHow is the back?\nAnd the knee?";

    expect(new PlanHasItsSkeleton()->apply($plan))->toBe($plan);
    Log::shouldHaveReceived('notice')->once()->with('Coach plan missed its skeleton', ['missing' => ['first line saying what today is for', 'warm-up line', 'at most one question'], 'lines' => 5]);
});

it('asks nothing of a rest day or a single weight beyond one question', function (): void {
    Log::spy();
    $rule = new PlanHasItsSkeleton;

    $rule->apply("Rest day after yesterday's pull. Walk 20 minutes.\nWhat is your body weight today?");
    $rule->apply('Bench: 82.5 kg for 3x5, two in the tank.');
    Log::shouldNotHaveReceived('notice');
});

it('still holds a rest day to one question', function (): void {
    Log::spy();

    new PlanHasItsSkeleton()->apply("Rest day.\nHow is the back?\nAnd sleep?");
    Log::shouldHaveReceived('notice')->once()->with('Coach plan missed its skeleton', ['missing' => ['at most one question'], 'lines' => 3]);
});

it('checks every plan the coach gives, not a quick tip', function (): void {
    Log::spy();
    linkedUser();
    classifierSays(MessageKind::CoachQuestion);
    fakeCoach(new FakeCoachAdvisor("Off the table: squat.\nToday: seated cable row 3x10 at 30 kg.\nThen preacher curl 4x3 at 37 kg.\nCardio: incline walk 8 min."));
    $chat = app(HandleInboundMessage::class);

    $chat->handle(telegramText('30 min, 3 things, go'));
    $chat->handle(telegramText('heat or ice?'));

    Log::shouldHaveReceived('notice')->once();
    expect(AnswerDepth::Plan->rules())->toHaveCount(1)
        ->and(AnswerDepth::Quick->rules())->toBe([]);
});
