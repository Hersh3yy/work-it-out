<?php

declare(strict_types=1);

use App\Ai\Agents\ClassifierAgent;
use App\Ai\Agents\CoachAgent;
use App\Ai\SdkMessageClassifier;
use App\Channels\HandleInboundMessage;
use App\Coach\AnswerDepth;
use App\Coach\Voices\Guide;
use App\Enums\MessageKind;
use Laravel\Ai\Ai;
use Tests\Fakes\FakeCoachAdvisor;

it('reads the kind of answer from the model, not from the word "suggest"', function (): void {
    Ai::fakeAgent(ClassifierAgent::class, [['kind' => 'coach_question', 'confidence' => 0.9, 'answer' => 'routine']]);

    $classification = app(SdkMessageClassifier::class)->classify('back felt sore, suggest some stretches?');

    expect($classification->answer)->toBe(AnswerDepth::Routine)
        ->and(AnswerDepth::for('back felt sore, suggest some stretches?'))->toBe(AnswerDepth::Plan);
});

it('maps every answer kind the classifier may give', function (string $answer, ?AnswerDepth $depth): void {
    expect(AnswerDepth::askedFor($answer))->toBe($depth);
})->with([
    ['session', AnswerDepth::Plan], ['routine', AnswerDepth::Routine], ['numbers', AnswerDepth::Numbers],
    ['explain', AnswerDepth::Explain], ['quick', AnswerDepth::Quick], ['none', null], ['', null],
]);

it('answers stretches with a routine and a weight question with numbers', function (AnswerDepth $asked, string $words): void {
    linkedUser();
    classifierSays(MessageKind::CoachQuestion)->asksFor($asked);
    $coach = fakeCoach(new FakeCoachAdvisor('1. Cat-camel 2x8'));

    app(HandleInboundMessage::class)->handle(telegramText($words));

    expect($coach->calls[0]['depth'])->toBe($asked);
})->with([
    [AnswerDepth::Routine, 'Back felt sore, suggest some stretches?'],
    [AnswerDepth::Numbers, 'Also suggest weight if you know'],
]);

it('falls back to the question\'s own words when the classifier gave no kind', function (): void {
    linkedUser();
    classifierSays(MessageKind::CoachQuestion);
    $coach = fakeCoach(new FakeCoachAdvisor('Bench 5x5 @ 82.5'));

    app(HandleInboundMessage::class)->handle(telegramText('suggest a session for today'));

    expect($coach->calls[0]['depth'])->toBe(AnswerDepth::Plan);
});

it('gives a routine no kilos and numbers no extra exercises', function (): void {
    expect(AnswerDepth::Routine->instruction())->toContain('no kg')
        ->and(AnswerDepth::Numbers->instruction())->toContain('Nothing else: no warm-up, no extra exercises')
        ->and(AnswerDepth::Plan->instruction())->toContain('What they asked for beats this shape');
});

it('asks nothing about a body part that healed', function (): void {
    $user = linkedUser();
    $user->limitations()->create(['body_area' => 'lower_back', 'note' => 'sore', 'started_on' => today()->subDays(30), 'resolved_at' => now()->subDays(8)]);
    classifierSays(MessageKind::CoachQuestion)->asksFor(AnswerDepth::Quick);
    fakeCoach(new FakeCoachAdvisor("Deadlift once a week works.\nHow is the lower back today?"));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('advice on getting back to deadlifting once a week'));

    expect($reply)->toBe('Deadlift once a week works.');
});

it('tells the coach to keep game numbers out of the chat', function (): void {
    expect(new CoachAgent(new Guide, '{}')->instructions())->toContain('never give readiness, HP, power or level numbers');
});
