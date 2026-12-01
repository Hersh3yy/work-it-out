<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\HandleInboundMessage;
use App\Models\ActivityLog;
use App\Models\ExerciseEntry;
use App\Models\User;
use Tests\Fakes\FakeSmartLogParser;

/*
 * A message that restates the entry an open question is about, or says the
 * app has what it needs, answers that question: it is never a new log.
 */

function runWithOpenQuestion(User $user, array $run = ['distance_meters' => 600], string $field = 'exercises.0.duration_seconds'): ActivityLog
{
    return app(RecordSmartLog::class)->handle($user, 'short run', workoutFacts(
        [['exercise_name' => 'Run'] + $run],
        ['questions' => [['field' => $field, 'question' => 'How long did the run take?']]],
    ))->log;
}

it('takes the restated time and distance as the run and closes the question', function (): void {
    $user = linkedUser();
    $log = runWithOpenQuestion($user);
    $parser = fakeSmartLogParser();

    $reply = app(HandleInboundMessage::class)->handle(telegramText('the run was 5 minutes 3 seconds, 570 metres'));

    $runs = ExerciseEntry::query()->where('workout_session_id', $log->loggable_id)->get();
    expect($parser->calls)->toBe([])
        ->and($runs)->toHaveCount(1)
        ->and($runs->first()->duration_seconds)->toBe(303)
        ->and($runs->first()->distance_meters)->toBe(570)
        ->and($log->fresh()->questions)->toBeNull()
        ->and($reply)->toBe('Updated: Run 570 m 5:03');
});

it('closes the question when the message says the answer is already there', function (): void {
    $user = linkedUser();
    $log = runWithOpenQuestion($user, ['distance_meters' => 570, 'duration_seconds' => 303], 'exercises.0.pace_seconds_per_km');
    $parser = fakeSmartLogParser();

    $reply = app(HandleInboundMessage::class)->handle(telegramText('You have the distance and the time, that is the pace.'));

    expect($parser->calls)->toBe([])
        ->and($log->fresh()->questions)->toBeNull()
        ->and($reply)->toBe('Right, no need to ask then: Run 570 m 5:03');
});

it('still logs a new run while a question about the last one is open', function (): void {
    $user = linkedUser();
    $log = runWithOpenQuestion($user);
    $parser = fakeSmartLogParser(FakeSmartLogParser::workout());

    app(HandleInboundMessage::class)->handle(telegramText('run 5k in 25 min'));

    expect($parser->calls)->toHaveCount(1)
        ->and($log->fresh()->questions)->not->toBeNull();
});

it('leaves the run alone when the correction names another exercise', function (): void {
    $user = linkedUser();
    $log = runWithOpenQuestion($user);
    $parser = fakeSmartLogParser(FakeSmartLogParser::workout());

    app(HandleInboundMessage::class)->handle(telegramText('the swim was 20 min'));

    expect($parser->calls)->toHaveCount(1)
        ->and($log->exerciseEntries()->first()->duration_seconds)->toBeNull();
});

it('does not spread a restated total over an entry of several sets', function (): void {
    $user = linkedUser();
    $log = runWithOpenQuestion($user, ['sets' => 8, 'distance_meters' => 400]);
    fakeSmartLogParser(FakeSmartLogParser::workout());

    app(HandleInboundMessage::class)->handle(telegramText('it was 25 min'));

    expect($log->exerciseEntries()->first()->setRows()->pluck('duration_seconds')->filter())->toBeEmpty();
});
