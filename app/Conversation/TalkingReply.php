<?php

declare(strict_types=1);

namespace App\Conversation;

use App\Actions\Coach\TalkWithCoach;
use App\Actions\SmartLog\RecordSmartLog;
use App\Channels\ReplyComposer;
use App\Coach\AsksTheCoach;
use App\Enums\LogSource;
use App\Exceptions\AiUnavailable;
use App\Goals\GoalReader;
use App\Goals\GoalReading;
use App\Interpretation\Interpreter;
use App\Limitations\LimitationCheck;
use App\Models\ActivityLog;
use App\Models\User;
use App\Profile\ProfileCheckIn;

/**
 * Free text with the talking coach on (config coach.talking.enabled): the
 * interpreter still saves logs and limitations, then the talking coach has
 * its turn on every message and decides itself how much to suggest. A goal
 * read from the message is offered by the coach, never saved on its own.
 */
final readonly class TalkingReply
{
    public function __construct(
        private Interpreter $interpreter,
        private RecordSmartLog $record,
        private ReplyComposer $replies,
        private LimitationCheck $limitationCheck,
        private ProfileCheckIn $checkIn,
        private LimitationConversation $limitations,
        private TalkWithCoach $coach,
    ) {}

    /**
     * @throws AiUnavailable
     */
    public function reply(User $user, string $text, LogSource $source): string
    {
        $interpretation = $this->interpreter->interpret($user, $text);

        if ($interpretation->isLimitation()) {
            return $this->thenTheCoach($user, $text, $this->limitations->reply($user, $text, $interpretation->limitation, $source));
        }

        if ($interpretation->isCoachQuestion() || ($interpretation->isNotUnderstood() && $this->coach->isTalkingWith($user))) {
            return (string) $this->coach->handle($user, $text, goalHeard: GoalReader::read($text));
        }

        if (! $interpretation->shouldRecord()) {
            return (string) $interpretation->reply;
        }

        $result = $this->record->handle($user, $text, $interpretation->parsed, $source);
        $limitationNote = $interpretation->alsoAboutLimitation()
            ? $this->limitations->noteOnLog($user, $text, $interpretation->limitation, $source, $result->log)
            : null;
        $lines = [$this->replies->receipt($result), $limitationNote];

        if ($result->log->questions === null || $result->log->questions === []) {
            $lines[] = $limitationNote === null ? $this->limitationCheck->for($user, $result->entries) : null;
            $lines[] = $this->checkIn->next($user);
        }

        return $this->thenTheCoach($user, $text, implode("\n\n", array_filter($lines)), $result->log, $interpretation->goal());
    }

    /**
     * After something was saved a coach outage must not throw: the kept-message
     * retry would replay the whole text and save it twice. A question gets a
     * busy line, a plain log its receipt alone.
     */
    private function thenTheCoach(User $user, string $text, string $receipt, ?ActivityLog $log = null, ?GoalReading $goal = null): string
    {
        try {
            $words = $this->coach->handle($user, $text, $receipt, $log, $goal);
        } catch (AiUnavailable) {
            $words = AsksTheCoach::in($text) || $log?->asksTheCoach() === true ? RespondToText::COACH_BUSY : null;
        }

        return $words === null ? $receipt : $receipt."\n\n".$words;
    }
}
