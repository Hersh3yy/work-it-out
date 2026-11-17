<?php

declare(strict_types=1);

use App\Channels\HandleInboundMessage;
use App\Coach\AnswerDepth;
use App\Coach\Rules\CommentIsTwoLinesAndOneAsk;
use App\Enums\CoachTurnKind;
use App\Enums\MessageKind;
use App\Models\AiCallRecord;
use App\Models\User;
use Tests\Fakes\FakeCoachAdvisor;
use Tests\Fakes\FakeLimitationParser;
use Tests\Fakes\FakeSmartLogParser;

/*
 * One reply per log that reads like a coach: after the receipt, a short
 * comment or one question back (Hiren, 17 Nov evening: "its robotic right
 * now. maybe a question back per log or a comment").
 */

function squatLogWithAside(): FakeSmartLogParser
{
    return new FakeSmartLogParser([
        'log_type' => 'workout',
        'summary' => 'Squat 3x5 @ 60 kg',
        'exercises' => [['exercise_name' => 'Squat', 'sets' => 3, 'reps' => 5, 'weight_kg' => 60.0]],
        'questions' => [],
        'aside' => [
            ['kind' => 'reason', 'said' => 'light, for mobility', 'exercise' => 'Squat', 'day' => null],
            ['kind' => 'history', 'said' => 'you were on 100 kg before the back issue', 'exercise' => 'Squat', 'day' => null],
        ],
    ]);
}

it('adds the coach\'s comment after the receipt of a log that asked nothing', function (): void {
    $user = linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser(squatLogWithAside());
    $coach = fakeCoach(new FakeCoachAdvisor("Sixty for mobility after 100 is the right call while the back settles.\nHow did the back feel on the way up?"));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('squat 3x5 60, light for mobility, was on 100 before the back'));

    expect($reply)->toStartWith("Logged: Squat 3x5 @ 60 kg\nSquat: light, for mobility; you were on 100 kg before the back issue.\nTrained: strength\n\nSixty for mobility")
        ->toEndWith('How did the back feel on the way up?')
        ->and($coach->calls)->toHaveCount(1)
        ->and($coach->calls[0]['depth'])->toBe(AnswerDepth::Quick)
        ->and($coach->calls[0]['question'])->toContain('They wrote:', 'The receipt:', 'Logged: Squat 3x5 @ 60 kg', '- reason about Squat: light, for mobility', '- history about Squat: you were on 100 kg');
    $this->assertDatabaseHas('coach_turns', ['user_id' => $user->id, 'kind' => 'comment', 'depth' => 'quick']);
});

it('answers instead of commenting when the message asks the coach', function (): void {
    linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser();
    $coach = fakeCoach(new FakeCoachAdvisor('Next: cable row 3x12 at 40 kg.'));

    app(HandleInboundMessage::class)->handle(telegramText('bench 3x5 70, what next?'));

    expect($coach->calls)->toHaveCount(1)
        ->and($coach->calls[0]['question'])->toBe('bench 3x5 70, what next?');
    $this->assertDatabaseHas('coach_turns', ['kind' => 'asked']);
    $this->assertDatabaseMissing('coach_turns', ['kind' => 'comment']);
});

it('folds the comment into the receipt\'s own question: no second ask', function (): void {
    linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser(FakeSmartLogParser::missingWeight());
    $coach = fakeCoach(new FakeCoachAdvisor("Incline after flat bench is a good order.\nHow heavy did it feel?"));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('incline db press 3x10'));

    expect($reply)->toBe("Logged: Incline DB Press 3x10\nTrained: strength\nWhat weight for the incline press?\n\nIncline after flat bench is a good order.")
        ->and($coach->calls[0]['question'])->toContain('The receipt already asks them something, so ask nothing');
});

it('never asks the same question as the coach\'s last message', function (): void {
    $user = linkedUser();
    $user->coachTurns()->create(['question' => 'bench 3x5 80', 'answer' => "Solid.\nHow did the back feel afterwards?", 'kind' => CoachTurnKind::Comment]);
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser();
    $coach = fakeCoach(new FakeCoachAdvisor("Three at 100 is a new top set.\nHow did the back feel afterwards?"));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('bench 3x5 100'));

    expect($reply)->toEndWith("\n\nThree at 100 is a new top set.")
        ->and($coach->calls[0]['question'])->toContain('Never ask "How did the back feel afterwards?" again');
});

it('sends the receipt alone when the coach is down or over budget', function (): void {
    linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser();
    $coach = fakeCoach()->failing();

    expect(app(HandleInboundMessage::class)->handle(telegramText('bench 3x5 100')))->toBe("Logged: Bench Press 3x5 @ 100 kg\nTrained: strength");
    $this->assertDatabaseCount('waiting_messages', 0);

    config(['ai.monthly_tokens_per_user' => 10]);
    AiCallRecord::create(['user_id' => User::query()->first()->id, 'agent' => 'x', 'input_tokens' => 20, 'output_tokens' => 0, 'created_at' => now()]);

    expect(app(HandleInboundMessage::class)->handle(telegramText('bench 3x5 100')))->toBe("Added to today's session: Bench Press 3x5 @ 100 kg\nTrained: strength")
        ->and($coach->calls)->toHaveCount(1);
});

it('comments on an update about a limitation too', function (): void {
    $user = linkedUser();
    $user->limitations()->create(['body_area' => 'lower_back', 'note' => 'strained', 'started_on' => today()->subDays(8)]);
    classifierSays(MessageKind::GoalOrInfo);
    fakeLimitationParser(new FakeLimitationParser(['is_limitation' => true, 'body_area' => 'lower_back', 'candidates' => [], 'severity' => null, 'duration_days' => null, 'started_days_ago' => null, 'note' => 'stiff in the morning']));
    $coach = fakeCoach(new FakeCoachAdvisor('Morning stiffness on day 9 is normal; the physio is the right call.'));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('not okay, stiff when I wake up, physio next week'));

    expect($reply)->toBe("Noted for your lower back, day 9. Say /better when it has healed.\n\nMorning stiffness on day 9 is normal; the physio is the right call.")
        ->and($coach->calls[0]['question'])->toContain('They wrote:');
});

it('cuts a comment to two lines and one question, in plain code', function (): void {
    $rule = new CommentIsTwoLinesAndOneAsk(lastAsk: 'How is the back today?');

    expect($rule->apply("Good session.\n\nHow is the back today?\nWhat did the squat feel like?\nOne more line."))
        ->toBe("Good session.\nWhat did the squat feel like?")
        ->and(new CommentIsTwoLinesAndOneAsk(askingAllowed: false)->apply("Good session.\nHow heavy?"))->toBe('Good session.');
});
