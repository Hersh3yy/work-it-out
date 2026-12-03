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

it('tells the model who speaks in the huddle, in the app\'s split, each in their own voice', function (): void {
    $instructions = new CoachAgent(new MorningHuddle, '{}')->instructions();

    expect($instructions)->toStartWith('You write the morning message for one person on Telegram. Their three coaches speak in it, one line each, in this order: Lt. Surge (strength and power), Shen (endurance and core), Latika (mobility, recovery and their limitations).')
        ->toContain('"Lt. Surge: ", "Shen: ", "Latika: "')
        ->toContain('never another coach\'s (power is Lt. Surge\'s, core is Shen\'s)')
        ->toContain("Lt. Surge:\nStrength coach with a military background")
        ->toContain("Latika:\nCoach for recovery");
});

it('introduces the guide as the app itself, not one of the coaches', function (): void {
    expect(new CoachAgent(new Guide, '{}')->instructions())->toStartWith('You are the Feetness guide, the voice of the app itself');
});

it('keeps a coach line in the huddle when its sentence about yesterday is cut', function (): void {
    $this->travelTo(now()->setTimezone('Europe/Amsterdam')->next('Tuesday')->setTime(8, 0));
    $user = activeLinkedUser();
    fakeCoach(new FakeCoachAdvisor("Tuesday: push day.\nLt. Surge: Yesterday was not logged. Push is fresh at 60, so we press.\nShen: Endurance is at 100, a short incline walk.\nLatika: The back is at 60, keep the floor work gentle.\nWarm-up: band pull-apart 2x15.\n1. Bench Press 5x5 @ 80 kg"));
    fakeChannel();

    $message = app(SendDailyCoaching::class)->handle($user);

    expect($message)->toContain("Lt. Surge: Push is fresh at 60, so we press.\nShen: Endurance is at 100")
        ->not->toContain('was not logged')
        ->and($message)->toStartWith(YesterdayLine::NOTHING);
});

it('logs a huddle that missed or doubled a coach, and sends it unchanged', function (): void {
    Log::spy();
    $answer = "Tuesday.\nLt. Surge: Press today.\nLt. Surge: Heavy.\nLatika: Gentle.";

    expect(new HuddleHasEachCoachOnce()->apply($answer))->toBe($answer);
    Log::shouldHaveReceived('notice')->once()->with('Morning huddle missed a coach line', ['coaches' => ['Lt. Surge', 'Shen']]);
});
