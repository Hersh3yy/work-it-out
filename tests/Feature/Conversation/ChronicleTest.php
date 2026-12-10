<?php

declare(strict_types=1);

use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\Telegram\TelegramChannel;
use App\Conversation\Commands\ChronicleCommand;
use App\Models\ChannelIdentity;
use App\Models\User;
use App\Profile\WeekChronicle;
use Carbon\CarbonImmutable;
use Tests\Fakes\FakeChatChannel;

function liftedOn(User $user, CarbonImmutable $day, array $exercises): void
{
    test()->travelTo($day->setTime(19, 0));
    app(RecordSmartLog::class)->handle($user, 'lifts', workoutFacts($exercises, ['logged_on' => $day->toDateString()]));
}

function chronicleWeek(): User
{
    $user = User::factory()->create(['current_weight_kg' => 100, 'training_days_per_week' => 3]);
    $monday = CarbonImmutable::parse('2026-11-30');
    liftedOn($user, $monday->subDays(10), [lift('Squat', 70.0, 5, 5), lift('Bench Press', 80.0, 5, 5)]);
    liftedOn($user, $monday, [lift('Squat', 80.0, 5, 5)]);
    liftedOn($user, $monday->addDays(3), [lift('Bench Press', 80.0, 5, 5), lift('Dumbbell Row', 36.0, 5, 5)]);
    test()->travelTo($monday->addDays(6)->setTime(19, 0));

    return $user;
}

it('tells the week: the days trained, the lifts that beat their best, the levels gained', function (): void {
    $week = WeekChronicle::for(chronicleWeek());

    expect($week->sessions())->toBe(2)
        ->and(array_column($week->days, 'trained'))->toBe([['Squat'], [], [], ['Bench Press', 'Dumbbell Row'], [], [], []])
        ->and($week->records)->toBe([['lift' => 'Squat', 'kg' => 80.0, 'before' => 70.0]])
        ->and($week->levels)->toBe([['member' => 'Squat', 'from' => 6, 'to' => 7]])
        ->and($week->battles)->toBe(['This week: 2 of 3 training days, 1 day left.']);
});

it('names a battle whose date fell in the week', function (): void {
    $user = chronicleWeek();
    $user->goals()->create(['kind' => 'event', 'name' => 'Rave', 'description' => 'dance all night', 'target_on' => '2026-12-05']);

    expect(WeekChronicle::for($user)->battles)->toContain('Rave: you arrived with Run fresh (HP 100), Hold a little tired (HP 70).');
});

it('sends the chronicle as a picture and answers with one line', function (): void {
    $user = chronicleWeek();
    ChannelIdentity::create(['user_id' => $user->id, 'provider' => 'telegram', 'external_id' => '4242']);
    app()->instance(TelegramChannel::class, $channel = new FakeChatChannel);

    $line = app(ChronicleCommand::class)->reply($user);

    expect($line)->toStartWith('This week: 2 days trained, 1 new best,')
        ->and($channel->pictures[0]['caption'])->toBe("The week's chronicle")
        ->and(getimagesizefromstring($channel->pictures[0]['png'])['mime'])->toBe('image/png');
});
