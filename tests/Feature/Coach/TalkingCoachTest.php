<?php

declare(strict_types=1);

use App\Channels\HandleInboundMessage;
use App\Coach\Rules\BarelyIsAFewLines;
use App\Coach\Rules\KeepsTheirExercises;
use App\Coach\SuggestLevel;
use App\Contracts\Ai\CoachChat;
use App\Conversation\RespondToText;
use App\Enums\CoachTurnKind;
use App\Enums\LogSource;
use App\Enums\MessageKind;
use App\Exceptions\AiUnavailable;
use App\Fitness\Member;
use App\Goals\Battle;
use App\Goals\GoalKind;
use App\Goals\GoalReader;
use App\Interpretation\Aside;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Tests\Fakes\FakeCoachAdvisor;
use Tests\Fakes\FakeCoachChat;
use Tests\Fakes\FakeSmartLogParser;

/*
 * The talking coach (Hiren, 14 Dec): one reply per message over the chat so
 * far, which decides itself how much to suggest; goals are offered, never
 * saved on their own.
 */

beforeEach(function (): void {
    config(['coach.talking.enabled' => true]);
    $this->travelTo(CarbonImmutable::parse('2026-12-13 14:00'));
});

function talkingCoach(FakeCoachChat $coach = new FakeCoachChat): FakeCoachChat
{
    app()->instance(CoachChat::class, $coach);

    return $coach;
}

function talkGoalSays(string $summary): void
{
    classifierSays(MessageKind::GoalOrInfo);
    fakeLimitationParser();
    fakeSmartLogParser(new FakeSmartLogParser(['log_type' => 'general', 'summary' => $summary, 'exercises' => [], 'questions' => []]));
}

function benchLog(): FakeSmartLogParser
{
    return new FakeSmartLogParser([
        'log_type' => 'workout',
        'summary' => 'Bench press 5x5 @ 80 kg',
        'exercises' => [['exercise_name' => 'Bench Press', 'sets' => 5, 'reps' => 5, 'weight_kg' => 80.0]],
        'questions' => [],
    ]);
}

it('answers a log with the receipt and the talking coach, not the old comment', function (): void {
    $user = linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser(benchLog());
    $old = fakeCoach(new FakeCoachAdvisor('old comment'));
    $coach = talkingCoach(new FakeCoachChat('Eighty for five clean sets, same as Tuesday.'));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('bench 5x5 80'));

    expect($reply)->toStartWith('Logged: Bench Press 5x5 @ 80 kg')
        ->toEndWith('Eighty for five clean sets, same as Tuesday.')
        ->and($old->calls)->toBe([])
        ->and($coach->calls)->toHaveCount(1)
        ->and($coach->calls[0]['message'])->toContain("They wrote:\nbench 5x5 80", 'never repeat it', 'Logged: Bench Press 5x5 @ 80 kg');
    $this->assertDatabaseHas('coach_turns', ['user_id' => $user->id, 'kind' => 'talk', 'depth' => 'barely', 'question' => 'bench 5x5 80']);
});

it('keeps a reply to a log to two lines without a list', function (): void {
    expect((new BarelyIsAFewLines)->apply("Clean sets.\n\n1. Squat 5x5 @ 80 kg\n2. Row 4x10 @ 50 kg\nHow did it feel?\nAnd the back?"))
        ->toBe("Clean sets.\nHow did it feel?");
});

it('logs an exercise they named that the coach dropped', function (): void {
    Log::spy();

    $answer = "1. Tricep Pulldown 4x10 @ 22.5 kg\n2. Face Pull 3x12 @ 20 kg";
    (new KeepsTheirExercises(['tricep pulldown', 'Arnold press']))->apply($answer);
    (new KeepsTheirExercises(['tricep pulldowns', 'face pulls']))->apply($answer);

    Log::shouldHaveReceived('notice')->once()->with('Coach dropped exercises they named', ['dropped' => ['Arnold press']]);
});

it('answers a question at the level the coach chose, with the chat so far and their habits', function (): void {
    $user = linkedUser();
    $this->travelTo(CarbonImmutable::parse('2026-12-13 08:00'));
    $user->coachTurns()->create(['question' => 'brief', 'answer' => "Sunday.\n1. Squat 5x5 @ 82.5 kg", 'kind' => CoachTurnKind::Daily, 'depth' => 'plan']);
    $this->travelTo(CarbonImmutable::parse('2026-12-13 13:00'));
    $user->activityLogs()->create(['raw_message' => 'snowboarding tomorrow', 'summary' => 'Snowboarding tomorrow', 'log_type' => 'general', 'logged_on' => '2026-12-13', 'source' => 'telegram']);
    $this->travelTo(CarbonImmutable::parse('2026-12-13 14:00'));
    classifierSays(MessageKind::CoachQuestion);
    $coach = talkingCoach(new FakeCoachChat("1. Pull-up 4x6\n2. Biceps curl 3x10 @ 12 kg", SuggestLevel::Partly, ['pull-ups', 'biceps']));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('40 min, pull-ups and biceps, suggest weights'));

    $context = $coach->calls[0]['context'];
    expect($reply)->toBe("1. Pull-up 4x6\n2. Biceps curl 3x10 @ 12 kg")
        ->and($context)->not->toHaveKey('recent_exchanges')
        ->and(array_column($context['conversation'], 'said'))->toBe(["Sunday.\n1. Squat 5x5 @ 82.5 kg", 'snowboarding tomorrow'])
        ->and(array_column($context['conversation'], 'from'))->toBe(['coach', 'them'])
        ->and($context['their_habits']['morning_plans_trained'])->toBe('0 of the last 1');
    $this->assertDatabaseHas('coach_turns', ['user_id' => $user->id, 'kind' => 'talk', 'depth' => 'partly']);
});

it('offers a goal it heard and saves it only after a yes', function (): void {
    $user = linkedUser();
    talkGoalSays('Goal: 5k on 4 January');
    talkingCoach(new FakeCoachChat('Three weeks is enough to build to 5k from your 1 km runs.', offerGoal: true));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('4th Jan we run 5k, till then we build up'));

    expect($reply)->toEndWith('Save "5k" on Mon 4 Jan 2027 as a goal? Reply yes.')
        ->and($user->goals()->count())->toBe(0);

    $saved = app(HandleInboundMessage::class)->handle(telegramText('yes'));

    expect($saved)->toBe('Goal saved: 5k on Mon 4 Jan, 22 days to go.')
        ->and($user->goals()->sole()->target_on?->toDateString())->toBe('2027-01-04');
});

it('neither saves nor offers a goal the coach judged a plan for a day, and asks no date', function (): void {
    $user = linkedUser();
    talkGoalSays('Goal: squat tomorrow');
    talkingCoach(new FakeCoachChat('Pull-ups and biceps today, squats tomorrow.', offerGoal: false));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('skip squats, do them tomorrow'));

    expect($reply)->not->toContain('Save "', 'When is it?')
        ->and($user->goals()->count())->toBe(0);
});

it('sends the receipt alone when the coach is down after a log', function (): void {
    linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser(benchLog());
    talkingCoach((new FakeCoachChat)->failing());

    expect(app(HandleInboundMessage::class)->handle(telegramText('bench 5x5 80')))->toStartWith('Logged: Bench Press 5x5 @ 80 kg')->not->toContain(RespondToText::COACH_BUSY)
        ->and(app(HandleInboundMessage::class)->handle(telegramText('bench 5x5 80, what next?')))->toEndWith(RespondToText::COACH_BUSY);
});

it('keeps a pure question when the coach is down', function (): void {
    $user = linkedUser();
    classifierSays(MessageKind::CoachQuestion);
    talkingCoach((new FakeCoachChat)->failing());

    expect(fn () => app(RespondToText::class)->reply($user, 'what should I do today?', LogSource::Telegram))->toThrow(AiUnavailable::class);
});

it('adds nothing after the receipt when the coach has nothing to add to a log', function (): void {
    linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser(benchLog());
    talkingCoach(new FakeCoachChat(''));

    expect(app(HandleInboundMessage::class)->handle(telegramText('bench 5x5 80')))->toBe('Logged: Bench Press 5x5 @ 80 kg'."\nTrained: strength");
});

it('dates a plan for 4 January said in December in the coming year', function (): void {
    $asides = Aside::fromPayload([
        ['kind' => 'intention', 'said' => 'run 5k', 'exercise' => null, 'day' => '2026-01-04'],
        ['kind' => 'history', 'said' => 'was on 100 kg', 'exercise' => null, 'day' => '2026-01-04'],
    ]);

    expect($asides[0]->day?->toDateString())->toBe('2027-01-04')
        ->and($asides[1]->day?->toDateString())->toBe('2026-01-04');
});

it('offers snowboarding tonight as a same-day battle and sets it on a yes, with the crew it calls on', function (): void {
    $user = linkedUser();
    classifierSays(MessageKind::CoachQuestion);
    talkingCoach(new FakeCoachChat("Snowboarding tonight, so the legs rest.\n1. Pull-up 4x6", SuggestLevel::Fully, offerGoal: true));

    $reply = app(HandleInboundMessage::class)->handle(telegramText('snowboarding tonight, prep me, 40 min'));

    expect($reply)->toEndWith('Make snowboarding today a battle? Reply yes.')
        ->and($user->goals()->count())->toBe(0);

    $set = app(HandleInboundMessage::class)->handle(telegramText('yes'));

    $goal = $user->goals()->sole();
    expect($goal->kind)->toBe(GoalKind::Sport)
        ->and($goal->target_on?->toDateString())->toBe('2026-12-13')
        ->and($goal->activity_log_id)->toBeNull()
        ->and($set)->toBe('Battle set: snowboarding on Sun 13 Dec, today. Your crew going in: Squat (HP 100), Hinge (HP 100), Hold (HP 100). /goals shows it.')
        ->and(Battle::demanded($goal))->toBe([Member::Squat, Member::Hinge, Member::Hold]);
});

it('tells the coach which members a battle calls on', function (): void {
    $user = linkedUser();
    $user->goals()->create(['kind' => GoalKind::Sport, 'name' => 'padel', 'description' => 'padel saturday', 'target_on' => '2026-12-19']);
    classifierSays(MessageKind::CoachQuestion);
    $coach = talkingCoach(new FakeCoachChat('Push and run stay fresh for Saturday.', SuggestLevel::Answer));

    app(HandleInboundMessage::class)->handle(telegramText('what should I train this week?'));

    expect($coach->calls[0]['context']['facts']['goals'][0]['calls_on'])->toBe(['Push', 'Run', 'Hold']);
});

it('reads a sport day before a lift word, and tonight as today', function (string $text, string $kind, ?string $day): void {
    $goal = GoalReader::read($text);

    expect($goal?->kind->value)->toBe($kind)
        ->and($goal?->targetOn?->toDateString())->toBe($day);
})->with([
    ['snowboarding tonight, light squats today', 'sport', '2026-12-13'],
    ['padel on saturday', 'sport', '2026-12-19'],
    ['I want to squat 100 by march', 'lift', '2027-03-01'],
    ['ski trip in 2 weeks', 'event', '2026-12-27'],
]);
