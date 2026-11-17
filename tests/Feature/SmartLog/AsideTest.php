<?php

declare(strict_types=1);

use App\Ai\Agents\SmartLogAgent;
use App\Ai\SdkSmartLogParser;
use App\Channels\AsideLine;
use App\Channels\HandleInboundMessage;
use App\Contracts\Ai\SmartLogParser;
use App\Enums\MessageKind;
use App\Interpretation\Aside;
use App\Interpretation\AsideKind;
use App\Models\User;
use Carbon\CarbonImmutable;
use Laravel\Ai\Ai;
use Tests\Fakes\FakeCoachAdvisor;
use Tests\Fakes\FakeSmartLogParser;

/*
 * The reader keeps the rest of the message: a past load, a reason, a plan
 * for another day, a feeling, a question. Typed in plain code, stored on
 * the log, worded back in the receipt (Hiren, 17 Nov evening: "more actual
 * reading of the user's message").
 */

function squatWithAside(array $aside): FakeSmartLogParser
{
    return new FakeSmartLogParser([
        'log_type' => 'workout',
        'summary' => 'Lat Pulldown 4x8 @ 60 kg, Squat 60 kg',
        'exercises' => [
            ['exercise_name' => 'Lat Pulldown', 'sets' => 4, 'reps' => 8, 'weight_kg' => 60.0],
            ['exercise_name' => 'Squat', 'sets' => 3, 'reps' => 5, 'weight_kg' => 60.0, 'notes' => 'light, for mobility'],
        ],
        'questions' => [],
        'aside' => $aside,
    ]);
}

it('stores what was said beside the sets, typed, and words it back in the receipt', function (): void {
    $user = linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser(squatWithAside([
        ['kind' => 'history', 'said' => 'you were on 100 kg before the back issue', 'exercise' => 'Squat', 'day' => null],
        ['kind' => 'reason', 'said' => 'light, for mobility', 'exercise' => 'Squat', 'day' => null],
        ['kind' => 'intention', 'said' => 'tomorrow: bench press, 1 set of 85 kg', 'exercise' => null, 'day' => today()->addDay()->toDateString()],
    ]));
    $coach = fakeCoach();

    $reply = app(HandleInboundMessage::class)->handle(telegramText('lat pulldown 4x8 60, squat 3x5 60 light for mobility, was on 100 before the back. Tomorrow bench, 1 set of 85'));

    $log = $user->activityLogs()->first();
    expect($reply)->toStartWith("Logged: Lat Pulldown 4x8 @ 60 kg, Squat 3x5 @ 60 kg\n")
        ->toContain("\nSquat: you were on 100 kg before the back issue; light, for mobility.\n")
        ->toContain("\nTomorrow (".today()->addDay()->format('D j M').'): bench press, 1 set of 85 kg.')
        ->and($log->aside)->toHaveCount(3)
        ->and($log->asides()[0]->kind)->toBe(AsideKind::History)
        ->and($log->asides()[2]->day?->toDateString())->toBe(today()->addDay()->toDateString())
        ->and($coach->calls)->toHaveCount(1)
        ->and($coach->calls[0]['question'])->toContain('They just sent a log');
});

it('sends the message to the coach when the reader found a question in it, without a question word', function (): void {
    linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser(squatWithAside([
        ['kind' => 'question', 'said' => 'two or three more things', 'exercise' => null, 'day' => null],
    ]));
    $coach = fakeCoach(new FakeCoachAdvisor('Add: leg press 3x10 at 80, calf raise 3x15.'));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('lat pulldown 4x8 60, squat 3x5 60. 2 or 3 more things'));

    expect($reply)->toEndWith('Add: leg press 3x10 at 80, calf raise 3x15.')
        ->not->toContain('two or three more things')
        ->and($coach->calls)->toHaveCount(1);
});

it('leaves a plain log without an aside line', function (): void {
    linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser();

    expect(app(HandleInboundMessage::class)->handle(telegramText('bench 3x5 100')))
        ->toStartWith("Logged: Bench Press 3x5 @ 100 kg\nTrained: strength\n\n");
    expect(User::query()->first()->activityLogs()->first()->aside)->toBeNull();
});

it('keeps the reader\'s aside items with a known kind and drops the rest, at most six', function (): void {
    useRealAdapter(SmartLogParser::class);
    Ai::fakeAgent(SmartLogAgent::class, [[
        'log_type' => 'workout', 'summary' => 'Squat 3x5 @ 60 kg', 'exercises' => [], 'questions' => [],
        'aside' => [
            ['kind' => 'reason', 'said' => 'light, for mobility', 'exercise' => 'Squat'],
            ['kind' => 'mood', 'said' => 'not a kind'],
            ['kind' => 'feeling', 'said' => ''],
            ['kind' => 'intention', 'said' => 'tomorrow: bench', 'day' => 'tomorrow'],
            ['kind' => 'intention', 'said' => 'Thursday: press', 'day' => '2026-11-19'],
            'junk',
            ['kind' => 'feeling', 'said' => 'a'], ['kind' => 'feeling', 'said' => 'b'], ['kind' => 'feeling', 'said' => 'c'], ['kind' => 'feeling', 'said' => 'd'],
        ],
    ]]);

    $aside = app(SdkSmartLogParser::class)->parse(User::factory()->make(), 'squat 60 light')['aside'];

    expect($aside)->toHaveCount(6)
        ->and($aside[0])->toBe(['kind' => 'reason', 'said' => 'light, for mobility', 'exercise' => 'Squat', 'day' => null])
        ->and($aside[1]['day'])->toBeNull()
        ->and($aside[2]['day'])->toBe('2026-11-19');
});

it('names the exercise an intention is about when its words do not', function (): void {
    $lines = AsideLine::forAll(Aside::fromPayload([
        ['kind' => 'intention', 'said' => 'tomorrow you will try 1 set of 85 kg', 'exercise' => 'Bench Press', 'day' => today()->addDays(3)->toDateString()],
        ['kind' => 'intention', 'said' => 'bench press, 1 set of 85 kg', 'exercise' => 'Bench Press', 'day' => null],
    ]));

    expect($lines)->toBe([
        today()->addDays(3)->format('D j M').': Bench Press, you will try 1 set of 85 kg.',
        'Planned: bench press, 1 set of 85 kg.',
    ]);
});

it('knows which intention is for a given day', function (): void {
    $asides = Aside::fromPayload([
        ['kind' => 'intention', 'said' => 'tomorrow: bench', 'day' => '2026-11-18'],
        ['kind' => 'history', 'said' => 'you were on 100 kg', 'day' => '2026-11-18'],
    ]);

    expect($asides[0]->isFor(CarbonImmutable::parse('2026-11-18')))->toBeTrue()
        ->and($asides[0]->isFor(CarbonImmutable::parse('2026-11-19')))->toBeFalse()
        ->and($asides[1]->isFor(CarbonImmutable::parse('2026-11-18')))->toBeFalse();
});
