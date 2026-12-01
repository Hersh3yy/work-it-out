<?php

declare(strict_types=1);

use App\Ai\Agents\LimitationAgent;
use App\Ai\SdkLimitationParser;
use App\Channels\HandleInboundMessage;
use App\Coach\CoachContext;
use App\Enums\BodyArea;
use App\Enums\MessageKind;
use App\Limitations\RedFlagScreen;
use App\Models\Limitation;
use App\Models\User;
use Laravel\Ai\Ai;
use Tests\Fakes\FakeLimitationParser;

/*
 * A limitation message that names a second body area keeps it: an update on
 * the area on file and a limitation of its own for the other one, so the
 * coach stops prescribing what loads it.
 */

function backAndAnotherArea(string $other, ?string $mainArea = 'lower_back', array $candidates = []): FakeLimitationParser
{
    return new FakeLimitationParser([
        'is_limitation' => true, 'body_area' => $mainArea, 'candidates' => $candidates, 'severity' => null,
        'duration_days' => null, 'started_days_ago' => null, 'note' => 'held up today',
        'other_areas' => [['body_area' => $other, 'note' => 'played up on the press']],
    ]);
}

function activeBack(User $user): Limitation
{
    return $user->limitations()->create(['body_area' => BodyArea::LowerBack, 'note' => 'strained deadlifting', 'started_on' => today()->subDays(11)]);
}

it('updates the back and starts a shoulder limitation from one message', function (): void {
    $user = linkedUser();
    $back = activeBack($user);
    classifierSays(MessageKind::Unknown);
    fakeLimitationParser(backAndAnotherArea('shoulder'));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('back held up, but the shoulder played up on the press'));

    $shoulder = $user->limitations()->active()->where('body_area', BodyArea::Shoulder)->first();
    expect($shoulder)->not->toBeNull()
        ->and($shoulder->note)->toBe('played up on the press')
        ->and($shoulder->activityLog->questions[0]['field'])->toBe(RedFlagScreen::FIELD)
        ->and($back->updates()->count())->toBe(1)
        ->and($reply)->toStartWith('Noted for your lower back, day 12.')
        ->and($reply)->toContain('Noted: shoulder: played up on the press.')
        ->and($reply)->toContain(RedFlagScreen::QUESTION)
        ->and(array_column(CoachContext::for($user)->toArray()['limitations'], 'area'))->toContain('shoulder', 'lower back');
});

it('updates both when the second area is on file too', function (): void {
    $user = linkedUser();
    $back = activeBack($user);
    $shoulder = $user->limitations()->create(['body_area' => BodyArea::Shoulder, 'note' => 'sore after swimming', 'started_on' => today()->subDays(3)]);
    classifierSays(MessageKind::Unknown);
    fakeLimitationParser(backAndAnotherArea('shoulder'));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('back held up, but the shoulder played up on the press'));

    expect($user->limitations()->count())->toBe(2)
        ->and($back->updates()->count())->toBe(1)
        ->and($shoulder->updates()->count())->toBe(1)
        ->and($reply)->toContain('Noted for your lower back')
        ->and($reply)->toContain('Noted for your shoulder');
});

it('asks the unclear area last, so a "1" picks the area and never answers the other screen', function (): void {
    $user = linkedUser();
    classifierSays(MessageKind::GoalOrInfo);
    fakeLimitationParser(backAndAnotherArea('knee', null, ['lower_back', 'upper_back']));
    $chat = app(HandleInboundMessage::class);

    $chat->handle(telegramText('hurt my back and my knee is sore'));
    $chat->handle(telegramText('1'));

    expect($user->limitations()->where('body_area', BodyArea::LowerBack)->exists())->toBeTrue()
        ->and($user->limitations()->where('body_area', BodyArea::Knee)->first()->red_flags)->toBeNull();
});

it('passes on only the other areas from the list, from the real reader', function (): void {
    Ai::fakeAgent(LimitationAgent::class, [[
        'is_limitation' => true, 'body_area' => 'lower_back', 'candidates' => [], 'severity' => null,
        'duration_days' => null, 'started_days_ago' => null, 'note' => 'held up today',
        'other_areas' => [['body_area' => 'shoulder', 'note' => 'played up on the press'], ['body_area' => 'spleen', 'note' => 'x'], ['body_area' => 'lower_back', 'note' => 'again']],
    ]]);

    $facts = (new SdkLimitationParser)->parse('back held up, but the shoulder played up on the press');

    expect($facts['other_areas'])->toBe([['body_area' => 'shoulder', 'note' => 'played up on the press']]);
});
