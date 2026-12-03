<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Coach\CoachContext;
use App\Enums\BodyArea;
use App\Fitness\BodyPartReadiness;
use App\Models\User;

function trainedOn(User $user, int $daysAgo, array $exercises): void
{
    app(RecordSmartLog::class)->handle($user, 'lifts', workoutFacts($exercises, ['logged_on' => today()->subDays($daysAgo)->toDateString()]));
}

it('leaves the hip and lower back tired for tomorrow after a squat, the shoulders fresh', function (): void {
    $this->travelTo(now()->setDate(2026, 12, 1)->setTime(9, 0));
    $user = User::factory()->create();
    trainedOn($user, 1, [lift('Squat', 80.0, 5, 5)]);

    $parts = BodyPartReadiness::for($user);

    expect($parts->of(BodyArea::Hip))->toBe(40)
        ->and($parts->of(BodyArea::LowerBack))->toBe(40)
        ->and($parts->of(BodyArea::Knee))->toBe(40)
        ->and($parts->of(BodyArea::Shoulder))->toBe(100)
        ->and($parts->line())->toBe('Body parts still recovering: lower back 40 (Squat, Mon 30 Nov), hip 40 (Squat, Mon 30 Nov), knee 40 (Squat, Mon 30 Nov). Every other part is fresh.');
});

it('follows the step table: 70 on the second day, fresh on the third, the newest session counts', function (): void {
    $user = User::factory()->create();
    trainedOn($user, 3, [lift('Bench Press')]);
    trainedOn($user, 2, [lift('Lat Pulldown')]);

    $parts = BodyPartReadiness::for($user);

    expect($parts->of(BodyArea::Chest))->toBe(100)
        ->and($parts->of(BodyArea::Shoulder))->toBe(70)
        ->and($parts->recovering()[0])->toMatchArray(['readiness' => 70, 'trained_by' => ['Lat Pulldown']]);
});

it('caps a part with an active limitation and says so', function (): void {
    $user = User::factory()->create();
    $user->limitations()->create(['body_area' => BodyArea::LowerBack, 'severity' => 'moderate', 'note' => 'strained', 'started_on' => today()->subDays(10)]);

    $parts = BodyPartReadiness::for($user);

    expect($parts->of(BodyArea::LowerBack))->toBe(60)
        ->and($parts->recovering())->toBe([['area' => 'lower back', 'readiness' => 60, 'trained_by' => [], 'trained_on' => null, 'limited' => true]])
        ->and($parts->line())->toBe('Body parts still recovering: lower back 60 (limitation). Every other part is fresh.');
});

it('reaches the coach, the morning brief and the app', function (): void {
    $user = User::factory()->create();
    trainedOn($user, 0, [lift('Deadlift', 100.0, 5, 5)]);

    expect(CoachContext::for($user)->toArray()['facts']['body_parts'][0]['trained_by'])->toBe(['Deadlift']);
    $this->actingAs($user, 'sanctum')->getJson('/api/me/overview')
        ->assertOk()
        ->assertJsonPath('body_parts.0.trained_by.0', 'Deadlift')
        ->assertJsonMissingPath('facts.body_parts');
});
