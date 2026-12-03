<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Models\User;

it('gives the app everything the home screen shows', function (): void {
    $this->travelTo(now()->startOfWeek()->addDays(2)->setTime(12, 0));
    $user = User::factory()->create(['name' => 'Hiren', 'training_days_per_week' => 3]);
    app(RecordSmartLog::class)->handle($user, "Yesterday did squats 5x5\n90 80 80 80 80", workoutFacts([
        ['exercise_name' => 'Squat', 'sets' => 5, 'reps' => 5, 'set_list' => [
            ['reps' => 5, 'weight_kg' => 90.0], ['reps' => 5, 'weight_kg' => 80.0], ['reps' => 5, 'weight_kg' => 80.0], ['reps' => 5, 'weight_kg' => 80.0], ['reps' => 5, 'weight_kg' => 80.0],
        ]],
    ], ['logged_on' => today()->subDay()->toDateString()]));
    $user->profileVersions()->create(['kind' => 'rolling', 'notes' => [['text' => 'Squats most weeks.', 'cites' => ['facts']]]]);

    $this->actingAs($user, 'sanctum')->getJson('/api/me/overview')
        ->assertOk()
        ->assertJsonPath('user.name', 'Hiren')
        ->assertJsonPath('facts.entered_by_user.training_days_per_week', 3)
        ->assertJsonPath('facts.this_week.sessions', 1)
        ->assertJsonPath('notes.items.0.text', 'Squats most weeks.')
        ->assertJsonPath('recent_logs.0.message', "Yesterday did squats 5x5\n90 80 80 80 80")
        ->assertJsonPath('recent_logs.0.entries.0.exercise_name', 'Squat')
        ->assertJsonPath('recent_logs.0.entries.0.set_list.0.weight_kg', 90)
        ->assertJsonPath('recent_logs.0.entries.0.set_list.1.weight_kg', 80)
        ->assertJsonPath('recent_logs.0.entries.0.volume_kg', 2050)
        ->assertJsonPath('recent_logs.0.logged_on', today()->subDay()->toDateString());
});

it('pages the message history and keeps users apart', function (): void {
    $user = User::factory()->create();
    $other = User::factory()->create();
    app(RecordSmartLog::class)->handle($user, 'bench', workoutFacts([lift('Bench Press')]));
    app(RecordSmartLog::class)->handle($other, 'squat', workoutFacts([lift('Squat')]));

    $this->actingAs($user, 'sanctum')->getJson('/api/logs')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.entries.0.exercise_name', 'Bench Press');
});

it('breaks the week volume down by session and exercise, summing to the week total', function (): void {
    $this->travelTo(now()->startOfWeek()->addDays(3)->setTime(12, 0));
    $user = User::factory()->create();
    app(RecordSmartLog::class)->handle($user, 'squats and rows', workoutFacts([
        ['exercise_name' => 'Squat', 'sets' => 5, 'reps' => 5, 'weight_kg' => 80.0],
        ['exercise_name' => 'Dumbbell Row', 'sets' => 5, 'reps' => 5, 'weight_kg' => 34.0],
    ], ['logged_on' => today()->subDays(2)->toDateString()]));
    app(RecordSmartLog::class)->handle($user, 'bench', workoutFacts([
        ['exercise_name' => 'Bench Press', 'sets' => 5, 'reps' => 5, 'weight_kg' => 80.0],
    ]));
    app(RecordSmartLog::class)->handle($user, 'last week', workoutFacts([
        ['exercise_name' => 'Deadlift', 'sets' => 1, 'reps' => 5, 'weight_kg' => 100.0],
    ], ['logged_on' => today()->subDays(7)->toDateString()]));

    $this->actingAs($user, 'sanctum')->getJson('/api/me/overview')
        ->assertOk()
        ->assertJsonPath('week_volume.total_kg', 4850)
        ->assertJsonPath('facts.this_week.volume_kg', 4850)
        ->assertJsonCount(2, 'week_volume.sessions')
        ->assertJsonPath('week_volume.sessions.0.date', today()->subDays(2)->toDateString())
        ->assertJsonPath('week_volume.sessions.0.total_kg', 2850)
        ->assertJsonPath('week_volume.sessions.0.exercises.1', ['name' => 'Dumbbell Row', 'volume_kg' => 850])
        ->assertJsonPath('week_volume.sessions.1.exercises.0', ['name' => 'Bench Press', 'volume_kg' => 2000]);
});

it('gives the app the crew with level, power and HP per member', function (): void {
    $user = User::factory()->create(['current_weight_kg' => 100]);
    app(RecordSmartLog::class)->handle($user, 'squats', workoutFacts([lift('Squat', 100.0, 5, 5)]));

    $this->actingAs($user, 'sanctum')->getJson('/api/me/overview')
        ->assertOk()
        ->assertJsonCount(6, 'crew')
        ->assertJsonPath('crew.0.member', 'squat')
        ->assertJsonPath('crew.0.level', 9)
        ->assertJsonPath('crew.0.hp', 40)
        ->assertJsonPath('crew.2.member', 'push');
});
