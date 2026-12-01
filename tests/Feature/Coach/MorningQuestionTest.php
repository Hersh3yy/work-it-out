<?php

declare(strict_types=1);

use App\Actions\Coach\SendDailyCoaching;
use App\Channels\Telegram\TelegramChannel;
use App\Coach\MorningQuestion;
use App\Coach\Rules\MorningEndsWithItsQuestion;
use App\Enums\CoachTurnKind;
use App\Models\Limitation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Fakes\FakeChatChannel;
use Tests\Fakes\FakeCoachAdvisor;

/*
 * The morning question is chosen in plain code. Two weeks of Mistral Medium
 * ended every morning with the back question and never asked the weight.
 */

const SAME_BACK_QUESTION_EVERY_DAY = "Legs, light.\n1. Squat 3x5 @ 60 kg\nHow does the lower back feel today?";

function dayZero(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-11-02');
}

function strainedBackOn(User $user, int $day): Limitation
{
    return $user->limitations()->create(['body_area' => 'lower_back', 'note' => 'strained', 'started_on' => dayZero()->addDays($day)->toDateString()]);
}

function morningOn(int $day): ?string
{
    test()->travelTo(dayZero()->addDays($day)->setTime(8, 0));

    return app(SendDailyCoaching::class)->handle(User::query()->sole());
}

function closingQuestion(string $message): ?string
{
    $last = last(explode("\n", $message));

    return str_ends_with($last, '?') ? $last : null;
}

beforeEach(function (): void {
    app()->instance(TelegramChannel::class, new FakeChatChannel);
    fakeCoach(new FakeCoachAdvisor(SAME_BACK_QUESTION_EVERY_DAY));
});

it('asks nothing, nothing, nothing, the back, the weight, nothing over six mornings', function (): void {
    $user = linkedUser();
    $user->bodyWeightLogs()->create(['logged_at' => dayZero()->subDays(2)->toDateString(), 'weight_kg' => 90]);
    $back = strainedBackOn($user, 0);
    $asked = [];

    foreach (range(1, 6) as $day) {
        $asked[] = closingQuestion((string) morningOn($day));

        if (in_array($day, [1, 2, 5], true)) {
            $back->updates()->create(['note' => 'a bit stiff', 'logged_on' => dayZero()->addDays($day)->toDateString()]);
        }
    }

    expect($asked)->toBe([null, null, null, 'How does the lower back feel today?', MorningQuestion::BODY_WEIGHT, null]);
});

it('asks the body weight before the limitation, even the day after a word on the back', function (): void {
    $user = linkedUser();
    $this->travelTo(dayZero()->setTime(19, 0));
    strainedBackOn($user, -10)->updates()->create(['note' => 'fine', 'logged_on' => dayZero()->toDateString()]);

    expect(closingQuestion((string) morningOn(1)))->toBe(MorningQuestion::BODY_WEIGHT);
});

it('asks how they feel for an illness, and never what the previous morning ended with', function (): void {
    $user = linkedUser();
    $user->bodyWeightLogs()->create(['logged_at' => dayZero()->toDateString(), 'weight_kg' => 90]);
    $user->limitations()->create(['note' => 'down with the flu', 'started_on' => dayZero()->subDays(5)->toDateString()]);
    $this->travelTo(dayZero()->setTime(8, 0));
    $user->coachTurns()->create(['question' => 'Morning message', 'answer' => "Rest.\nHow are you feeling today?", 'kind' => CoachTurnKind::Daily]);

    expect(MorningQuestion::for($user))->toBeNull();

    $this->travelTo(dayZero()->addDay()->setTime(8, 0));
    $user->coachTurns()->create(['question' => 'Morning message', 'answer' => 'Rest.', 'kind' => CoachTurnKind::Daily]);

    expect(MorningQuestion::for($user))->toBe('How are you feeling today?');
});

it('cuts the question the model ended a line with and keeps one asked inside a line', function (): void {
    $answer = "Back still stiff? Then legs light today. Ready?\n\n1. Squat 3x5 @ 60 kg\nHow does the lower back feel today?";

    expect(new MorningEndsWithItsQuestion(MorningQuestion::BODY_WEIGHT)->apply($answer))
        ->toBe("Back still stiff? Then legs light today.\n\n1. Squat 3x5 @ 60 kg\n".MorningQuestion::BODY_WEIGHT)
        ->and(new MorningEndsWithItsQuestion(null)->apply($answer))
        ->toBe("Back still stiff? Then legs light today.\n\n1. Squat 3x5 @ 60 kg");
});
