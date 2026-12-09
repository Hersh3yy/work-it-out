<?php

declare(strict_types=1);

namespace App\Actions\Coach;

use App\Channels\ChatChannels;
use App\Coach\AnswerDepth;
use App\Coach\CoachBudget;
use App\Coach\HuddleLines;
use App\Coach\LoggedAfterwards;
use App\Coach\MorningQuestion;
use App\Coach\Review\PlannedLine;
use App\Coach\Rules\GoalComesFromTheGoalsTable;
use App\Coach\Rules\HuddleHasEachCoachOnce;
use App\Coach\Rules\MorningEndsWithItsQuestion;
use App\Coach\Rules\MorningHasItsCoachLines;
use App\Coach\Rules\MorningOpensWithYesterday;
use App\Coach\Rules\MorningSparesRecoveringParts;
use App\Coach\YesterdayLine;
use App\Enums\BodyArea;
use App\Enums\CoachTurnKind;
use App\Exceptions\AiUnavailable;
use App\Exceptions\ChatUnavailable;
use App\Exceptions\RecipientUnreachable;
use App\Fitness\BodyPartReadiness;
use App\Fitness\QualitySheet;
use App\Goals\GoalFacts;
use App\Models\ChannelIdentity;
use App\Models\ExerciseEntry;
use App\Models\User;

/**
 * The morning message: the coach writes first, from the living context,
 * what today is for. Stored as a coach turn of kind "daily" (so a reply
 * within the follow-up window goes to the coach) and sent on every linked
 * chat whose provider has a channel. Blocking the bot turns it off.
 */
final readonly class SendDailyCoaching
{
    private const string BRIEF = 'Morning message for %s, %s. Nobody asked; you write first. Say what today is for, given their plan (training days a week), what they trained in the last 7 days, the goal the app names below and their limitation: either one session they can walk in with, or a rest or walk instruction with its reason. A session has a warm-up line, then numbered exercises with sets x reps and a load in kg: a lift they did before moves one small step up (2.5 kg, or two reps) when its last sets were all completed, a new lift gets a starting load from a lift on record, and a lift they said they want back gets its next step and the sign that unlocks the step after. Up to 10 short lines: the day and what it is for, then the session. The app adds a line from each of the three coaches after your first line; write no coach lines yourself. Start with the day, not with a greeting or their name. The app opens the message with a line saying what was logged yesterday: do not say yourself whether yesterday was logged, planned or skipped. A session of yours whose logged_afterwards is no or partly is never sent again unchanged: change it. Ask no question: the app adds the closing question itself. Name the qualities today is for and the nearest goal from the lines the app adds below; their numbers are computed, quote them, never change them.';

    private const string NO_GOAL = 'No goal on file: name no goal, not even one from the profile notes.';

    private const int RESTING_BELOW = 70;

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
        $coachLines = HuddleLines::for($user);

        return $this->coach->handle(
            $user,
            $this->brief($qualities, BodyPartReadiness::for($user), $goal).self::notDone($user).self::coachLines($coachLines),
            AnswerDepth::Plan,
            CoachTurnKind::Daily,
            new GoalComesFromTheGoalsTable($goal),
            new MorningSparesRecoveringParts(self::resting($user)),
            new MorningOpensWithYesterday($this->yesterday->for($user)),
            new MorningEndsWithItsQuestion(MorningQuestion::for($user)),
            new MorningHasItsCoachLines($coachLines),
            new HuddleHasEachCoachOnce,
        )->answer;
    }

    /**
     * The coach lines the app adds after the first line, so the session agrees with them.
     *
     * @param  list<string>  $lines
     */
    private static function coachLines(array $lines): string
    {
        return "\nThe app adds these coach lines after your first line; the session must agree with them (a part they call recovering gets no direct work):\n".implode("\n", $lines);
    }

    /** @return list<BodyArea> the body parts still recovering hard (below 70), which today's session leaves alone */
    private static function resting(User $user): array
    {
        $parts = BodyPartReadiness::for($user);

        return array_values(array_filter(BodyArea::cases(), static fn (BodyArea $area): bool => $area !== BodyArea::Other && $parts->of($area) < self::RESTING_BELOW));
    }

    /** The last morning session when nothing of it was logged after, so today's is not the same again. */
    private static function notDone(User $user): string
    {
        $last = $user->coachTurns()->daily()->first();

        if ($last === null) {
            return '';
        }

        $planned = array_map(static fn (PlannedLine $line): string => $line->exercise, PlannedLine::allIn($last->answer));
        $logged = ExerciseEntry::query()->whereHas('activityLog', static fn ($q) => $q->where('user_id', $user->id))
            ->where('created_at', '>', $last->created_at)->pluck('exercise_name');

        return $planned === [] || LoggedAfterwards::verdict($last->answer, $logged) !== LoggedAfterwards::NO
            ? ''
            : "\nYour last morning session was not done: ".implode(', ', $planned).'. Do not send it again: change at least two of its exercises, or make today lighter.';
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
