<?php

declare(strict_types=1);

use App\Ai\Agents\CoachAgent;
use App\Coach\CoachContext;
use App\Coach\Voices\Guide;
use App\Conversation\Commands\ChronicleCommand;
use App\Conversation\Commands\FocusCommand;
use App\Fitness\Energy;
use App\Fitness\WeekFocusChoice;
use App\Models\User;
use Carbon\CarbonImmutable;

it('reads the pick in plain words or by coach', function (string $words, ?Energy $energy): void {
    expect(WeekFocusChoice::energyFor($words))->toBe($energy);
})->with([
    ['lifting', Energy::Lift], ['Endurance', Energy::Last], ['recovery', Energy::Heal],
    ['Lt. Surge', Energy::Lift], ['shen', Energy::Last], ['Latika', Energy::Heal], ['padel', null],
]);

it('picks this week on a weekday, the coming week on a Sunday, and changes on a second pick', function (): void {
    $user = User::factory()->create();
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00'));

    expect(app(FocusCommand::class)->reply($user, 'lifting'))->toBe('This week leans on lifting: Lt. Surge plans it with you. Change it any time this week with /focus.')
        ->and(app(FocusCommand::class)->reply($user, 'endurance'))->toStartWith('This week leans on endurance: Shen')
        ->and($user->weekFocuses()->count())->toBe(1);

    $this->travelTo(CarbonImmutable::parse('2026-12-06 19:00'));

    expect(app(FocusCommand::class)->reply($user, 'recovery'))->toStartWith('The week of 7 Dec leans on recovery: Latika')
        ->and(WeekFocusChoice::thisWeek($user))->toBe(Energy::Last);
});

it('answers an unknown word with the choice and what this week leans on', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00'));
    $user = User::factory()->create();
    app(FocusCommand::class)->reply($user, 'lifting');

    expect(app(FocusCommand::class)->reply($user))->toBe('This week leans on lifting. '.FocusCommand::ASK);
});

it('tells the coach what the week leans on, and how to plan it', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00'));
    $user = User::factory()->create();
    expect(CoachContext::for($user)->toArray()['this_week_leans_on'])->toBeNull();

    app(FocusCommand::class)->reply($user, 'lifting');

    expect(CoachContext::for($user)->toArray()['this_week_leans_on'])->toBe(['focus' => 'lifting', 'coach' => 'Lt. Surge', 'qualities' => ['strength', 'power']])
        ->and(new CoachAgent(new Guide, '{}')->instructions())->toContain('most of each session this week goes to its qualities');
});

it('asks for the coming week in the Sunday chronicle until it is picked', function (): void {
    $user = User::factory()->create();
    $this->travelTo(CarbonImmutable::parse('2026-12-06 19:00'));

    expect(app(ChronicleCommand::class)->reply($user))->toEndWith(FocusCommand::ASK);

    app(FocusCommand::class)->reply($user, 'lifting');

    expect(app(ChronicleCommand::class)->reply($user))->not->toContain('/focus');
});

it('on a Sunday, speaks of the coming week', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 19:30'));
    $user = User::factory()->create();
    app(FocusCommand::class)->reply($user, 'lifting');

    expect(app(FocusCommand::class)->reply($user))->toBe('The week of 14 Dec leans on lifting. '.FocusCommand::ASK);
});
