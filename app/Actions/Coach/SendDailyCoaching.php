<?php

declare(strict_types=1);

namespace App\Actions\Coach;

use App\Channels\ChatChannels;
use App\Coach\AnswerDepth;
use App\Coach\CoachBudget;
use App\Coach\MorningQuestion;
use App\Coach\Rules\GoalComesFromTheGoalsTable;
use App\Coach\Rules\HuddleHasEachCoachOnce;
use App\Coach\Rules\MorningEndsWithItsQuestion;
use App\Coach\Rules\MorningOpensWithYesterday;
use App\Coach\YesterdayLine;
use App\Enums\CoachTurnKind;
use App\Exceptions\AiUnavailable;
use App\Exceptions\ChatUnavailable;
use App\Exceptions\RecipientUnreachable;
use App\Fitness\BodyPartReadiness;
use App\Fitness\QualitySheet;
use App\Goals\GoalFacts;
use App\Models\ChannelIdentity;
use App\Models\User;

/**
 * The morning message: the coach writes first, from the living context,
 * what today is for. Stored as a coach turn of kind "daily" (so a reply
 * within the follow-up window goes to the coach) and sent on every linked
 * chat whose provider has a channel. Blocking the bot turns it off.
 */
final readonly class SendDailyCoaching
{
    private const string BRIEF = 'Morning message for %s, %s. Nobody asked; you write first. Say what today is for, given their plan (training days a week), what they trained in the last 7 days, the goal the app names below and their limitation: either one session they can walk in with, or a rest or walk instruction with its reason. A session has a warm-up line, then numbered exercises with sets x reps and a load in kg: a lift they did before moves one small step up (2.5 kg, or two reps) when its last sets were all completed, a new lift gets a starting load from a lift on record, and a lift they said they want back gets its next step and the sign that unlocks the step after. Up to 12 short lines: the day and what it is for, one line from each of the three coaches, then the session. Start with the day, not with a greeting or their name. The app opens the message with a line saying what was logged yesterday: do not say yourself whether yesterday was logged, planned or skipped. A session of yours whose logged_afterwards is no or partly is never sent again unchanged: change it. Ask no question: the app adds the closing question itself. Name the qualities today is for and the nearest goal from the lines the app adds below; their numbers are computed, quote them, never change them.';

    private const string NO_GOAL = 'No goal on file: name no goal, not even one from the profile notes.';

    public const string COULD_NOT_WRITE = "The coach couldn't write your morning message today: the AI was busy. Ask me anything whenever you like and I'll answer.";

    public function __construct(
        private TakeCoachTurn $coach,
        private CoachBudget $budget,
        private ChatChannels $channels,
        private YesterdayLine $yesterday,
    ) {}

    /**
     * The message sent, or null when this person is over budget this month.
     *
     * @throws AiUnavailable
     */
    public function handle(User $user): ?string
    {
        if ($this->budget->exhaustedFor($user)) {
            return null;
        }

        $message = $this->write($user);
        $user->channelIdentities->each(fn (ChannelIdentity $identity) => $this->deliver($user, $identity, $message));

        return $message;
    }

    /**
     * The model writes the day; plain code says yesterday, the goal and the closing question.
     *
     * @throws AiUnavailable
     */
    private function write(User $user): string
    {
        $qualities = QualitySheet::for($user);
        $goal = GoalFacts::for($user, $qualities->power)->nearestLine();

        return $this->coach->handle(
            $user,
            $this->brief($qualities, BodyPartReadiness::for($user), $goal),
            AnswerDepth::Plan,
            CoachTurnKind::Daily,
            new GoalComesFromTheGoalsTable($goal),
            new MorningOpensWithYesterday($this->yesterday->for($user)),
            new MorningEndsWithItsQuestion(MorningQuestion::for($user)),
            new HuddleHasEachCoachOnce,
        )->answer;
    }

    private function brief(QualitySheet $qualities, BodyPartReadiness $bodyParts, ?string $goal): string
    {
        return sprintf(self::BRIEF, now()->format('l'), today()->toDateString())."\n\n".$qualities->todayLine()."\n".$bodyParts->line()."\n".($goal ?? self::NO_GOAL);
    }

    /** After the last failed try: one line instead of a day skipped in silence. */
    public function tellCouldNotWrite(User $user): void
    {
        $user->channelIdentities->each(fn (ChannelIdentity $identity) => $this->deliver($user, $identity, self::COULD_NOT_WRITE));
    }

    /**
     * One chat failing must not stop the others or repeat the message on them.
     */
    private function deliver(User $user, ChannelIdentity $identity, string $message): void
    {
        try {
            $this->channels->for($identity->provider)?->send($identity->external_id, $message);
        } catch (RecipientUnreachable) {
            $user->update(['daily_coaching_hour' => null]);
        } catch (ChatUnavailable $e) {
            report($e);
        }
    }
}
