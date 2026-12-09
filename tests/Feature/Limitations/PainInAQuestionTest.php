<?php

declare(strict_types=1);

use App\Channels\HandleInboundMessage;
use App\Coach\AnswerDepth;
use App\Enums\MessageKind;
use App\Limitations\PainSaid;
use Tests\Fakes\FakeCoachAdvisor;
use Tests\Fakes\FakeLimitationParser;

it('hears pain in plain code: a pain word and a body part', function (string $text, bool $pain): void {
    expect(PainSaid::in($text))->toBe($pain);
})->with([
    ['Back felt sore..I need to run more often. Suggest some stretches ?', true],
    ['my knee hurts a bit, what can I do?', true],
    ['suggest a pull session for 40 min', false],
    ['sore throat today', false],
    ['what should I do for my back?', false],
]);

it('puts soreness in a question on file before the coach answers it', function (): void {
    $user = linkedUser();
    classifierSays(MessageKind::CoachQuestion)->asksFor(AnswerDepth::Routine);
    $reader = fakeLimitationParser(new FakeLimitationParser([
        'is_limitation' => true, 'body_area' => 'lower_back', 'candidates' => [], 'severity' => 'mild',
        'duration_days' => null, 'started_days_ago' => 0, 'note' => 'back felt sore after squats and a run',
    ]));
    $coach = fakeCoach(new FakeCoachAdvisor("For the back today:\n1. Cat-camel 2x8"));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('Back felt sore..I need to run more often. Suggest some stretches ?'));

    expect($reader->calls)->toHaveCount(1)
        ->and($user->limitations()->where('body_area', 'lower_back')->exists())->toBeTrue()
        ->and($coach->calls[0]['depth'])->toBe(AnswerDepth::Routine)
        ->and($reply)->toContain('1. Cat-camel 2x8');
});

it('asks the injury reader nothing for a question without pain', function (): void {
    linkedUser();
    classifierSays(MessageKind::CoachQuestion);
    $reader = fakeLimitationParser();
    fakeCoach(new FakeCoachAdvisor('Pull day.'));

    app(HandleInboundMessage::class)->handle(telegramText('suggest a pull session for 40 min'));

    expect($reader->calls)->toBe([]);
});
