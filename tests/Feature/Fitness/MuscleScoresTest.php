<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Coach\CoachContext;
use App\Fitness\MuscleMap;
use App\Fitness\MuscleScores;
use App\Models\User;
use Carbon\CarbonImmutable;

function musclesUser(): User
{
    return User::factory()->create(['current_weight_kg' => 100]);
}

function trainedThe(User $user, string $day, array $exercises): void
{
    test()->travelTo(CarbonImmutable::parse($day)->setTime(19, 0));
    app(RecordSmartLog::class)->handle($user, 'x', workoutFacts($exercises, ['logged_on' => $day]));
}

function group(array $scores, string $group): array
{
    return collect($scores)->firstWhere('group', $group);
}

it('maps an exercise to the muscles it mainly works and its helpers', function (string $exercise, array $groups): void {
    expect(MuscleMap::for($exercise))->toBe($groups);
})->with([
    ['Bench Press', ['chest' => 1.0, 'shoulders' => 0.5, 'arms' => 0.5]],
    ['Tricep Pulldown', ['arms' => 1.0]],
    ['Straight Arm Pulldown', ['back' => 1.0]],
    ['Lat Pulldown', ['back' => 1.0, 'arms' => 0.5]],
    ['Prone Leg Curl', ['legs' => 1.0]],
    ['Preacher Curl', ['arms' => 1.0]],
    ['Deadlift', ['legs' => 1.0, 'back' => 0.5, 'core' => 0.5]],
    ['Lying Leg Raises', ['core' => 1.0]],
    ['Run', []],
]);

it('scores a muscle group by its hard sets against ten a week, helpers counting half', function (): void {
    $user = musclesUser();
    trainedThe($user, '2026-12-08', [lift('Bench Press', 80.0, 5, 5), lift('Cable Fly', 12.0, 3, 10)]);
    test()->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));

    $scores = MuscleScores::for($user);

    expect(group($scores, 'chest'))->toMatchArray(['score' => 80, 'sets' => 8.0, 'from' => ['Bench Press', 'Cable Fly']])
        ->and(group($scores, 'shoulders'))->toMatchArray(['score' => 40, 'sets' => 4.0])
        ->and(group($scores, 'arms'))->toMatchArray(['score' => 25, 'sets' => 2.5])
        ->and(group($scores, 'back')['score'])->toBe(0);
});

it('weighs legs by their sets and their cardio minutes together', function (): void {
    $user = musclesUser();
    trainedThe($user, '2026-12-08', [lift('Squat', 80.0, 5, 5), ['exercise_name' => 'Run', 'distance_meters' => 5000, 'duration_seconds' => 4500]]);
    test()->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));

    $legs = group(MuscleScores::for($user), 'legs');

    // 5 of 10 sets (0.5) and 75 of 150 cardio minutes (0.5): 50.
    expect($legs)->toMatchArray(['score' => 50, 'sets' => 5.0, 'cardio_minutes' => 75]);
});

it('keeps last week apart from this week', function (): void {
    $user = musclesUser();
    trainedThe($user, '2026-12-01', [lift('Lat Pulldown', 55.0, 10, 10)]);
    test()->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));

    expect(group(MuscleScores::for($user), 'back'))->toMatchArray(['score' => 0, 'last_week' => 100]);
});

it('gives the coach and the app the scores', function (): void {
    $user = musclesUser();
    trainedThe($user, '2026-12-09', [lift('Bench Press', 80.0, 5, 5)]);

    expect(CoachContext::for($user)->toArray()['facts']['muscle_groups'][0])->toMatchArray(['group' => 'chest', 'score' => 50]);
    $this->actingAs($user, 'sanctum')->getJson('/api/me/overview')->assertOk()->assertJsonPath('muscle_groups.0.score', 50)->assertJsonMissingPath('facts.muscle_groups');
});
