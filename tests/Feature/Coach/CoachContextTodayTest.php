<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Coach\CoachContext;
use App\Coach\LoggedAfterwards;
use App\Enums\CoachTurnKind;
use App\Models\User;

/*
 * The coach sees the day: what was logged today, what was said about the
 * back today, what they said yesterday they would do today, and whether a
 * plan it gave was then trained (ClickUp 123kjkdqm61: a plan for the
 * evening that did not see the afternoon's row).
 */

function planTurn(User $user, string $answer, string $kind = 'asked', string $depth = 'plan', int $minutesAgo = 60): void
{
    $turn = $user->coachTurns()->create(['question' => 'plan?', 'answer' => $answer, 'kind' => CoachTurnKind::from($kind), 'depth' => $depth]);
    $turn->created_at = now()->subMinutes($minutesAgo);
    $turn->save();
}

it('gives the coach today: what was logged, what was said about a limitation, and what they said they would do today', function (): void {
    $user = User::factory()->create();
    $limitation = $user->limitations()->create(['body_area' => 'lower_back', 'note' => 'strained', 'started_on' => today()->subDays(8)]);
    trainedDaysAgo($user, 1, lift('Squat', 60.0, 3, 5));
    $record = app(RecordSmartLog::class);
    $record->handle($user, 'row 5x5 36', workoutFacts([lift('Dumbbell Row', 36.0, 5, 5)]));
    $log = $record->handle($user, 'not okay this morning', ['log_type' => 'general', 'summary' => 'Update on lower back: not okay this morning', 'exercises' => [], 'questions' => []])->log;
    $limitation->updates()->create(['activity_log_id' => $log->id, 'note' => 'not okay this morning', 'logged_on' => today()->toDateString()]);
    $user->activityLogs()->create(['source' => 'telegram', 'log_type' => 'workout', 'raw_message' => 'x', 'summary' => 'x', 'logged_on' => today()->subDay()->toDateString(), 'aside' => [
        ['kind' => 'intention', 'said' => 'bench press, 1 set of 85 kg', 'exercise' => 'Bench Press', 'day' => today()->toDateString()],
        ['kind' => 'intention', 'said' => 'deadlift on Friday', 'exercise' => null, 'day' => today()->addDays(2)->toDateString()],
        ['kind' => 'history', 'said' => 'you were on 100 kg', 'exercise' => 'Squat', 'day' => null],
    ]]);

    $today = CoachContext::for($user)->toArray()['today'];

    expect($today['date'])->toBe(today()->toDateString())
        ->and($today['logged'])->toBe(['Dumbbell Row 5x5 @ 36 kg'])
        ->and($today['said_about_limitations'])->toBe(['not okay this morning'])
        ->and($today['planned'])->toBe([['said_on' => today()->subDay()->toDateString(), 'plan' => 'bench press, 1 set of 85 kg']]);
});

it('shows what was said beside the sets with each recent log', function (): void {
    $user = User::factory()->create();
    $user->activityLogs()->create(['source' => 'telegram', 'log_type' => 'workout', 'raw_message' => 'squat 60 light', 'summary' => 'Squat 60 kg', 'logged_on' => today()->toDateString(), 'aside' => [
        ['kind' => 'reason', 'said' => 'light, for mobility', 'exercise' => 'Squat', 'day' => null],
    ]]);
    $user->activityLogs()->create(['source' => 'telegram', 'log_type' => 'workout', 'raw_message' => 'bench 3x5 80', 'summary' => 'Bench Press 3x5 @ 80 kg', 'logged_on' => today()->toDateString()]);

    $logs = CoachContext::for($user)->toArray()['recent_logs'];

    expect($logs[0])->not->toHaveKey('also_said')
        ->and($logs[1]['also_said'])->toBe(['reason: light, for mobility']);
});

it('marks each plan with whether it was logged afterwards', function (): void {
    $user = User::factory()->create();
    planTurn($user, "Tuesday. Pull day.\n1. Warm-up: 5 min incline walk.\n2. Chest-supported row 4x10 at 25 kg (protects the back).\n3. Assisted Pull Up 4x5 at 40 kg.\n\nHow does the back feel?", kind: 'daily', minutesAgo: 300);
    planTurn($user, "1. Bench Press 3x5 @ 80 kg\n2. Leg Curl 3x10 @ 41 kg", minutesAgo: 200);
    planTurn($user, 'Rest today; walk 20 minutes.', minutesAgo: 150);
    planTurn($user, "Yes, heat helps.\n1. Not a plan", depth: 'quick', minutesAgo: 100);
    $this->travel(-45)->minutes();
    app(RecordSmartLog::class)->handle($user, 'row', workoutFacts([lift('Dumbbell Row', 36.0, 5, 5)]));
    $this->travelBack();
    planTurn($user, "1. Squat 3x5 @ 60 kg\n2. Lat Pulldown 4x8 @ 60 kg", minutesAgo: 30);

    $exchanges = CoachContext::for($user)->toArray()['recent_exchanges'];

    expect($exchanges[0]['logged_afterwards'])->toBe('partly')
        ->and($exchanges[1]['logged_afterwards'])->toBe('no')
        ->and($exchanges[2])->not->toHaveKey('logged_afterwards')
        ->and($exchanges[3])->not->toHaveKey('logged_afterwards')
        ->and($exchanges[4]['logged_afterwards'])->toBe('no');
});

it('counts a plan as done when every numbered exercise was logged, by name or by catalogue entry', function (): void {
    $plan = "1. Warm-up: 5 min walk\n2. Bench Press 3x5 @ 80 kg\n3. Chest-supported row 4x10 at 25 kg";

    expect(LoggedAfterwards::verdict($plan, ['Bench Press', 'Dumbbell Row']))->toBe('yes')
        ->and(LoggedAfterwards::verdict($plan, ['bench']))->toBe('partly')
        ->and(LoggedAfterwards::verdict($plan, ['Leg Curl']))->toBe('no')
        ->and(LoggedAfterwards::verdict($plan, []))->toBe('no')
        ->and(LoggedAfterwards::verdict('Rest day. Walk 20 min.', ['Bench Press']))->toBeNull();
});
