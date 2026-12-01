<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\ReplyComposer;
use App\Enums\MessageKind;
use App\Interpretation\Interpreter;
use App\Models\ExerciseEntry;
use Tests\Fakes\FakeSmartLogParser;

/*
 * The forms in tests/Evals/workouts.txt, each as the reader should return it
 * (the fake parser), through the named rules and the writer. The number the
 * log ends up with is the app's arithmetic, never the model's.
 */
function readForm(string $text, array $exercises, array $overrides = []): array
{
    $user = linkedUser();
    classifierSays(MessageKind::Workout);
    fakeSmartLogParser(new FakeSmartLogParser(workoutFacts($exercises, $overrides)));

    $interpretation = app(Interpreter::class)->interpret($user, $text);
    $result = $interpretation->shouldRecord() ? app(RecordSmartLog::class)->handle($user, $text, $interpretation->parsed) : null;

    return [
        'parsed' => $interpretation->parsed,
        'reply' => $interpretation->reply,
        'lines' => $result === null ? [] : array_map(app(ReplyComposer::class)->entry(...), $result->entries),
        'question' => $interpretation->parsed['questions'][0]['question'] ?? null,
    ];
}

it('takes "10 pushups" as complete: bodyweight, nothing to ask', function (): void {
    $read = readForm('10 pushups', [
        ['exercise_name' => 'Push-ups', 'sets' => 1, 'reps' => 10, 'bodyweight' => true],
    ], ['questions' => [['field' => 'exercises.0.weight_kg', 'question' => 'What weight for the push-ups?']]]);

    expect($read['question'])->toBeNull()
        ->and($read['lines'])->toBe(['Push-ups 10 reps (bodyweight)']);
});

it('reads the assisted machine\'s kg as help from the name alone', function (): void {
    $read = readForm('Did 5x5 assisted pull up (45kg)', [
        ['exercise_name' => 'Assisted Pull-up', 'sets' => 5, 'reps' => 5, 'weight_kg' => 45.0, 'bodyweight' => true],
    ]);

    expect($read['parsed']['exercises'][0]['assisted'])->toBeTrue()
        ->and($read['parsed']['exercises'][0]['bodyweight'])->toBeFalse()
        ->and($read['lines'])->toBe(['Assisted Pull-up 5x5, 45 kg help']);
});

it('gives every exercise of a superset the rounds', function (): void {
    $read = readForm("Did a superset\n10 pushups\n12 lying leg raises\n40 second plank\n\n4 of those", [
        ['exercise_name' => 'Push-ups', 'sets' => 4, 'reps' => 10, 'bodyweight' => true, 'group' => 'Superset'],
        ['exercise_name' => 'Lying Leg Raise', 'sets' => 1, 'reps' => 12, 'bodyweight' => true, 'group' => 'Superset'],
        ['exercise_name' => 'Plank', 'sets' => null, 'duration_seconds' => 40, 'bodyweight' => true, 'group' => 'Superset'],
    ]);

    expect(array_column($read['parsed']['exercises'], 'sets'))->toBe([4, 4, 4])
        ->and($read['lines'])->toBe(['Push-ups 4x10 (bodyweight)', 'Lying Leg Raise 4x12 (bodyweight)', 'Plank 4x40s']);
});

it('converts pounds and miles itself and keeps what was said', function (): void {
    $read = readForm('bench 3x8 185 lb, ran 3 miles in 27 min', [
        ['exercise_name' => 'Bench Press', 'sets' => 3, 'reps' => 8, 'weight_lb' => 185.0],
        ['exercise_name' => 'Run', 'distance_miles' => 3.0, 'duration_seconds' => 1620],
    ]);

    expect($read['parsed']['exercises'][0]['weight_kg'])->toBe(83.91)
        ->and($read['parsed']['exercises'][0]['notes'])->toBe('185 lb')
        ->and($read['parsed']['exercises'][1]['distance_meters'])->toBe(4828)
        ->and($read['lines'])->toBe(['Bench Press 3x8 @ 83.91 kg', 'Run 4.83 km 27 min']);
});

it('doubles plates per side and says the bar is not counted', function (): void {
    $read = readForm('preacher curls, curl bar, 11.25kg a side, 3x10', [
        ['exercise_name' => 'Preacher Curl', 'sets' => 3, 'reps' => 10, 'per_side_kg' => 11.25],
    ]);

    expect($read['parsed']['exercises'][0]['weight_kg'])->toBe(22.5)
        ->and($read['parsed']['exercises'][0]['notes'])->toBe('11.25 kg a side, bar not counted')
        ->and($read['question'])->toBeNull();
});

it('keeps a cable load per side as one stack, the way a dumbbell stays per hand', function (): void {
    $read = readForm('cable fly 4x10, 12 kg per side', [
        ['exercise_name' => 'Cable Fly', 'sets' => 4, 'reps' => 10, 'weight_kg' => null, 'per_side_kg' => 12.0, 'notes' => 'per side'],
    ]);
    $saved = ExerciseEntry::query()->sole();

    expect((float) $saved->weight_kg)->toBe(12.0)
        ->and($saved->setRows()->pluck('weight_kg')->map(fn ($kg): float => (float) $kg)->all())->toBe([12.0, 12.0, 12.0, 12.0])
        ->and($saved->notes)->toBe('per side, 12 kg per side')
        ->and($read['question'])->toBeNull()
        ->and($read['lines'])->toBe(['Cable Fly 4x10 @ 12 kg']);
});

it('keeps a dumbbell load per side too, and still doubles plates on a bar', function (string $name, float $kg): void {
    $read = readForm("{$name} 3x10 10 a side", [
        ['exercise_name' => $name, 'sets' => 3, 'reps' => 10, 'per_side_kg' => 10.0],
    ]);

    expect($read['parsed']['exercises'][0]['weight_kg'])->toBe($kg);
})->with([
    'dumbbell' => ['Dumbbell Bench Press', 10.0],
    'cable crossover' => ['Cable Crossover', 10.0],
    'barbell' => ['Barbell Row', 20.0],
]);

it('saves a warm-up set and the work sets of one lift as one entry with every set', function (): void {
    $read = readForm('warmed up on supine press, one set of 8 at 40, then 5 sets of 8 at 80', [
        ['exercise_name' => 'Supine Press', 'sets' => 1, 'reps' => 8, 'weight_kg' => 40.0],
        ['exercise_name' => 'Supine Press', 'sets' => 5, 'reps' => 8, 'weight_kg' => 80.0],
    ]);
    $saved = ExerciseEntry::query()->sole();

    expect($saved->setRows()->pluck('weight_kg')->map(fn ($kg): float => (float) $kg)->all())->toBe([40.0, 80.0, 80.0, 80.0, 80.0, 80.0])
        ->and($saved->setRows()->pluck('reps')->all())->toBe([8, 8, 8, 8, 8, 8])
        ->and($saved->sets)->toBe(6)
        ->and((float) $saved->weight_kg)->toBe(80.0)
        ->and($read['lines'])->toBe(['Supine Press 6x8 @ 40, 80, 80, 80, 80, 80 kg'])
        ->and($read['question'])->toBeNull();
});

it('joins two loads of one accessory and points a later question at the right lift', function (): void {
    $read = readForm('cable curls 3x12 on 10 then 2x12 on 12.5, rows after', [
        ['exercise_name' => 'Cable Curl', 'sets' => 3, 'reps' => 12, 'weight_kg' => 10.0],
        ['exercise_name' => 'cable curl', 'set_list' => [['reps' => 12, 'weight_kg' => 12.5], ['reps' => 12, 'weight_kg' => null]], 'weight_kg' => 12.5],
        ['exercise_name' => 'Seated Row', 'sets' => 3, 'reps' => 10, 'weight_kg' => null],
    ], ['questions' => [['field' => 'exercises.2.weight_kg', 'question' => 'What weight for the rows?']]]);

    expect(array_column($read['parsed']['exercises'], 'exercise_name'))->toBe(['Cable Curl', 'Seated Row'])
        ->and(array_column($read['parsed']['exercises'][0]['set_list'], 'weight_kg'))->toBe([10.0, 10.0, 10.0, 12.5, 12.5])
        ->and($read['parsed']['questions'][0]['field'])->toBe('exercises.1.weight_kg')
        ->and(ExerciseEntry::query()->count())->toBe(2);
});

it('leaves the same lift apart when another exercise came between', function (): void {
    $read = readForm('squat 3x5 100, lunges 3x10 20, squat 2x5 80', [
        lift('Squat', 100.0, 3, 5),
        lift('Lunge', 20.0, 3, 10),
        lift('Squat', 80.0, 2, 5),
    ]);

    expect(array_column($read['parsed']['exercises'], 'exercise_name'))->toBe(['Squat', 'Lunge', 'Squat']);
});

it('works the time out from a pace and a distance', function (): void {
    $read = readForm('ran 5k at 6:00/km', [
        ['exercise_name' => 'Run', 'distance_meters' => 5000, 'pace_seconds_per_km' => 360],
    ]);

    expect($read['parsed']['exercises'][0]['duration_seconds'])->toBe(1800)
        ->and($read['lines'])->toBe(['Run 5 km 30 min']);
});

it('reads an m before seconds as minutes and saves the run as written', function (): void {
    $read = readForm('short treadmill run today 5m 3sec 0.57km', [
        ['exercise_name' => 'Run', 'distance_meters' => 500, 'duration_seconds' => 180],
    ], ['questions' => [['field' => 'exercises.0.pace_seconds_per_km', 'question' => 'What was the pace per km?']]]);
    $saved = ExerciseEntry::query()->sole();

    expect($saved->distance_meters)->toBe(570)
        ->and($saved->duration_seconds)->toBe(303)
        ->and($read['question'])->toBeNull()
        ->and($read['lines'])->toBe(['Run 570 m 5:03']);
});

it('pairs two written runs with the two runs in order', function (): void {
    $read = readForm('two runs: 1.2km in 7:40, then 800 metres in 4 min 50 sec', [
        ['exercise_name' => 'Run', 'distance_meters' => 1200, 'duration_seconds' => 460],
        ['exercise_name' => 'Run', 'distance_meters' => 800, 'duration_seconds' => 240],
    ]);

    expect(array_column($read['parsed']['exercises'], 'duration_seconds'))->toBe([460, 290])
        ->and(array_column($read['parsed']['exercises'], 'distance_meters'))->toBe([1200, 800]);
});

it('leaves the reader\'s time when the message names hours or more times than runs', function (string $text, int $seconds): void {
    $read = readForm($text, [
        ['exercise_name' => 'Run', 'distance_meters' => 10000, 'duration_seconds' => $seconds],
    ]);

    expect($read['parsed']['exercises'][0]['duration_seconds'])->toBe($seconds);
})->with([
    'hours' => ['ran 10k in 1h 5 min', 3900],
    'a rest as well' => ['ran 10k in 52 min, rested 3 min, walked home', 3120],
    'a pace' => ['ran 10k at 5:30/km', 3300],
]);

it('asks the time of a run too fast or too slow to be true and saves none', function (int $meters, int $seconds, string $question): void {
    $read = readForm('run', [
        ['exercise_name' => 'Run', 'distance_meters' => $meters, 'duration_seconds' => $seconds],
    ]);

    expect($read['parsed']['exercises'][0]['duration_seconds'])->toBeNull()
        ->and($read['question'])->toBe($question)
        ->and(ExerciseEntry::query()->sole()->duration_seconds)->toBeNull();
})->with([
    'faster than 25 km/h' => [3000, 300, 'How long did the 3 km run take?'],
    'slower than 1 km/h' => [450, 3600, 'How long did the 0.45 km run take?'],
]);

it('saves a brisk run and a slow incline walk without asking', function (string $name, int $meters, int $seconds): void {
    $read = readForm('cardio', [
        ['exercise_name' => $name, 'distance_meters' => $meters, 'duration_seconds' => $seconds],
    ]);

    expect($read['question'])->toBeNull()
        ->and($read['parsed']['exercises'][0]['duration_seconds'])->toBe($seconds);
})->with([
    'run at 13 km/h' => ['Run', 3250, 900],
    'incline walk at 3 km/h' => ['Incline Treadmill Walk', 600, 720],
]);

it('drops a pace question on a run that has its time and distance', function (): void {
    $read = readForm('easy run 2.4 km in 14 min', [
        ['exercise_name' => 'Run', 'distance_meters' => 2400, 'duration_seconds' => 840],
    ], ['questions' => [['field' => 'exercises.0.pace_seconds_per_km', 'question' => 'What was the pace per km?']]]);

    expect($read['parsed']['questions'])->toBe([])
        ->and($read['lines'])->toBe(['Run 2.4 km 14 min']);
});

it('drops a question for a value the exercise already has, and keeps one for a missing value', function (): void {
    $read = readForm('easy run 2.4 km in 14 min, then rows 3x10', [
        ['exercise_name' => 'Run', 'distance_meters' => 2400, 'duration_seconds' => 840],
        ['exercise_name' => 'Seated Row', 'sets' => 3, 'reps' => 10, 'weight_kg' => null],
    ], ['questions' => [
        ['field' => 'exercises.0.duration_seconds', 'question' => 'What was the pace per km?'],
        ['field' => 'exercises.1.weight_kg', 'question' => 'What weight for the rows?'],
    ]]);

    expect(array_column($read['parsed']['questions'], 'field'))->toBe(['exercises.1.weight_kg']);
});

it('still asks the reps of "3 more sets of bench press 70"', function (): void {
    $read = readForm('I did 3 more sets of bench press 70', [
        ['exercise_name' => 'Bench Press', 'sets' => 3, 'reps' => null, 'weight_kg' => 70.0],
    ]);

    expect($read['question'])->toBe('How many reps per set for Bench Press at 70 kg?');
});

it('keeps intervals as sets with a distance each and no weight question', function (): void {
    $read = readForm('8x400m', [
        ['exercise_name' => 'Run', 'sets' => 8, 'distance_meters' => 400],
    ]);

    expect($read['question'])->toBeNull()
        ->and($read['lines'])->toBe(['Run 8x400 m']);
});

it('keeps the effort said for all sets and for one set', function (): void {
    $read = readForm('squat 5x5 100 left 2 in the tank; bench 80 3 sets last to failure at 6', [
        ['exercise_name' => 'Squat', 'sets' => 5, 'reps' => 5, 'weight_kg' => 100.0, 'rir' => 2],
        ['exercise_name' => 'Bench Press', 'set_list' => [
            ['reps' => 8, 'weight_kg' => 80.0], ['reps' => 8, 'weight_kg' => 80.0], ['reps' => 6, 'weight_kg' => 80.0, 'rir' => 0],
        ]],
    ]);

    expect($read['lines'])->toBe(['Squat 5x5 @ 100 kg, 2 in reserve', 'Bench Press 80 kg × 8, 8, 6 (to failure)']);
});

it('runs a whole catalogue through the reader and prints each result beside its expected shape', function (): void {
    linkedUser();
    classifierSays(MessageKind::Workout);
    $parser = fakeSmartLogParser(new FakeSmartLogParser(supersetFacts()));
    $file = tempnam(sys_get_temp_dir(), 'catalogue');
    file_put_contents($file, "# a comment\n\nDid a superset\\n10 pushups\\n40 second plank\\n4 of those\tsuperset x4\n");

    $this->artisan('log:parse', ['--file' => $file])
        ->expectsOutput('01 | Did a superset\n10 pushups\n40 second plank\n4 of those')
        ->expectsOutput('   expected  superset x4')
        ->expectsOutput('   got       workout: Push-ups 4x10 bodyweight [Superset]; Lying Leg Raise 4x12 bodyweight [Superset]; Plank 4x? s 40 bodyweight [Superset]')
        ->assertSuccessful();

    expect($parser->calls[0]['message'])->toBe("Did a superset\n10 pushups\n40 second plank\n4 of those");
    unlink($file);
});
