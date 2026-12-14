<?php

declare(strict_types=1);

namespace App\Conversation;

use App\Actions\Coach\AnswerCoachQuestion;
use App\Actions\Coach\CommentOnLog;
use App\Actions\Goals\RecordGoal;
use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\ReplyComposer;
use App\Coach\AnswerDepth;
use App\Coach\AsksTheCoach;
use App\Enums\LogSource;
use App\Exceptions\AiUnavailable;
use App\Goals\GoalReply;
use App\Interpretation\Interpretation;
use App\Interpretation\Interpreter;
use App\Limitations\LimitationCheck;
use App\Models\ActivityLog;
use App\Models\User;
use App\Profile\ProfileCheckIn;

/**
 * Free text that needs the AI: the interpreter decides between a log, a
 * limitation and a coach question, and this acts on it. A message can do
 * two things at once: log a workout and say how the back is, or log and
 * ask ("bench 3x5 70, what next?"); then the receipt comes first and the
 * coach answers the same message after it. A message that logs and asks
 * nothing gets the coach's comment after the receipt. Used by the chat front desk and,
 * when the AI was down, by the job that retries a kept message, so both
 * take exactly the same path. With the talking coach on, TalkingReply
 * answers instead.
 */
final readonly class RespondToText
{
    public const string COACH_BUSY = "The coach is busy right now, so that question didn't get through. Ask it again in a few minutes; the log above is saved.";

    public function __construct(
        private Interpreter $interpreter,
        private RecordSmartLog $record,
        private ReplyComposer $replies,
        private LimitationCheck $limitationCheck,
        private ProfileCheckIn $checkIn,
        private LimitationConversation $limitations,
        private AnswerCoachQuestion $coach,
        private CommentOnLog $comments,
        private RecordGoal $goals,
        private TalkingReply $talking,
    ) {}

    /**
     * @throws AiUnavailable
     */
    public function reply(User $user, string $text, LogSource $source): string
    {
        if (config('coach.talking.enabled')) {
            return $this->talking->reply($user, $text, $source);
        }

        $interpretation = $this->interpreter->interpret($user, $text);

        if ($interpretation->isLimitation()) {
            return $this->thenTheCoach($user, $text, $this->limitations->reply($user, $text, $interpretation->limitation, $source), null, $interpretation->classification->answer);
        }

        if ($interpretation->isCoachQuestion() || ($interpretation->isNotUnderstood() && $this->coach->isTalkingWith($user))) {
            return $this->coach->handle($user, $text, $interpretation->classification->answer);
        }

        if (! $interpretation->shouldRecord()) {
            return (string) $interpretation->reply;
        }

        $result = $this->record->handle($user, $text, $interpretation->parsed, $source);
        $lines = [$this->replies->receipt($result)];
        $limitationNote = $interpretation->alsoAboutLimitation()
            ? $this->limitations->noteOnLog($user, $text, $interpretation->limitation, $source, $result->log)
            : null;
        $lines[] = $limitationNote;
        $lines[] = $this->goalLine($user, $interpretation, $result->log);

        if ($result->log->questions === null || $result->log->questions === []) {
            $lines[] = $limitationNote === null ? $this->limitationCheck->for($user, $result->entries) : null;
            $lines[] = $this->checkIn->next($user);
        }

        return $this->thenTheCoach($user, $text, implode("\n\n", array_filter($lines)), $result->log, $interpretation->classification->answer);
    }

    private function goalLine(User $user, Interpretation $interpretation, ActivityLog $log): ?string
    {
        $reading = $interpretation->goal();

        if ($reading === null) {
            return null;
        }

        $goal = $this->goals->handle($user, $log, $reading);

        return $goal->target_on === null ? null : GoalReply::saved($goal);
    }

    /**
     * The coach's turn after something was saved: an answer when the message
     * asks (by its words, AsksTheCoach, or because the reader found a question
     * beside the sets), else a comment. A coach outage here must not throw:
     * the kept-message retry would replay the whole text and save it twice.
     */
    private function thenTheCoach(User $user, string $text, string $reply, ?ActivityLog $log, ?AnswerDepth $asked = null): string
    {
        if (! AsksTheCoach::in($text) && $log?->asksTheCoach() !== true) {
            $comment = $this->comments->handle($user, $text, $reply, $log);

            return $comment === null ? $reply : $reply."\n\n".$comment;
        }

        try {
            return $reply."\n\n".$this->coach->handle($user, $text, $asked);
        } catch (AiUnavailable) {
            return $reply."\n\n".self::COACH_BUSY;
        }
    }
}
