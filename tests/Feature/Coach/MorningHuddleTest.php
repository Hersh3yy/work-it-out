<?php

declare(strict_types=1);

use App\Actions\Coach\SendDailyCoaching;
use App\Ai\Agents\CoachAgent;
use App\Coach\Rules\HuddleHasEachCoachOnce;
use App\Coach\Voices\Guide;
use App\Coach\Voices\MorningHuddle;
use App\Coach\YesterdayLine;
use App\Enums\CoachTurnKind;
use Illuminate\Support\Facades\Log;
use Tests\Fakes\FakeCoachAdvisor;

it('gives the morning to the three coaches and the rest of the day to the guide', function (): void {
    expect(CoachTurnKind::Daily->voice())->toBeInstanceOf(MorningHuddle::class)
        ->and(CoachTurnKind::Asked->voice())->toBeInstanceOf(Guide::class)
        ->and(CoachTurnKind::Comment->voice())->toBeInstanceOf(Guide::class);
});

it('tells the model the app writes the coach lines, in the app\'s split', function (): void {
    $instructions = new CoachAgent(new MorningHuddle, '{}')->instructions();

    expect($instructions)->toStartWith('You write the morning message for one person on Telegram: one line about what today is for, then the session. The app adds a line from each of their three coaches (Lt. Surge for strength and power, Shen for endurance and core, Latika for mobility, recovery and their limitations)')
        ->toContain('Write no coach lines yourself');
});

it('introduces the guide as the app itself, not one of the coaches', function (): void {
    expect(new CoachAgent(new Guide, '{}')->instructions())->toStartWith('You are the Feetness guide, the voice of the app itself');
});

it('replaces the coach lines the model wrote with the ones written from the numbers', function (): void {
    $this->travelTo(now()->setTimezone('Europe/Amsterdam')->next('Tuesday')->setTime(8, 0));
    $user = activeLinkedUser();
    fakeCoach(new FakeCoachAdvisor("Tuesday: push day.\nLt. Surge: Yesterday was not logged. Push is fresh at 60, so we press.\nShen: Endurance is at 100, a short incline walk.\nLatika: The back is at 60, keep the floor work gentle.\nWarm-up: band pull-apart 2x15.\n1. Leg Extension 3x12 @ 40 kg"));
    fakeChannel();

    $message = app(SendDailyCoaching::class)->handle($user);

    expect($message)->toStartWith(YesterdayLine::NOTHING."\nTuesday: push day.\n\nLt. Surge: ")
        ->not->toContain('was not logged')
        ->not->toContain('fresh at 60')
        ->and(substr_count($message, 'Lt. Surge: '))->toBe(1)
        ->and(substr_count($message, 'Shen: '))->toBe(1)
        ->and(substr_count($message, 'Latika: '))->toBe(1)
        ->and($message)->toContain("Warm-up: band pull-apart 2x15.\n1. Leg Extension 3x12 @ 40 kg");
});

it('logs a huddle that missed or doubled a coach, and sends it unchanged', function (): void {
    Log::spy();
    $answer = "Tuesday.\nLt. Surge: Press today.\nLt. Surge: Heavy.\nLatika: Gentle.";

    expect(new HuddleHasEachCoachOnce()->apply($answer))->toBe($answer);
    Log::shouldHaveReceived('notice')->once()->with('Morning huddle missed a coach line', ['coaches' => ['Lt. Surge', 'Shen']]);
});
