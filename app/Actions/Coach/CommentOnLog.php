<?php

declare(strict_types=1);

namespace App\Actions\Coach;

use App\Coach\AnswerDepth;
use App\Coach\CoachBudget;
use App\Coach\Rules\CommentIsTwoLinesAndOneAsk;
use App\Coach\Rules\PlainWordsInChat;
use App\Enums\CoachTurnKind;
use App\Exceptions\AiUnavailable;
use App\Interpretation\Aside;
use App\Limitations\HealedAreas;
use App\Models\ActivityLog;
use App\Models\User;

/**
 * The coach's comment on a log that asked nothing: after the receipt, one
 * or two lines that read what the person said beside the sets, and at most
 * one question back (Hiren, 17 Nov: "its robotic right now. maybe a
 * question back per log or a comment"). One quick model call per log, about
 * a cent; the monthly budget applies, the daily question cap does not. When
 * the coach is down the receipt goes alone: a log is never held for a comment.
 */
final readonly class CommentOnLog
{
    private const string BRIEF = 'They just sent a log and the app replied with the receipt below. Write your comment on it: at most two short lines in your voice. The first reacts to what they said beside the sets (their reason, their history, their plan for another day, how it felt) or, when they said nothing beside the sets, to the numbers against their recent logs. The second, when it earns its place, is one question back that moves the plan forward: how it felt, a number you are missing, the next step.%s No greeting, no praise for its own sake, no plan they did not ask for, no repeat of the receipt, no advice for a plan on another day beyond one line. Nothing else.';

    private const string ASK_NOTHING = 'The receipt already asks them something, so ask nothing: a comment only.';

    private const string NOT_THE_LAST_ASK = 'Never ask "%s" again: that was your last question to them.';

    public function __construct(
        private TakeCoachTurn $coach,
        private CoachBudget $budget,
    ) {}

    /**
     * The comment, or null when there is none to add: over budget, or the coach is down.
     */
    public function handle(User $user, string $said, string $receipt, ?ActivityLog $log = null): ?string
    {
        if ($this->budget->exhaustedFor($user)) {
            return null;
        }

        $lastAsk = $user->coachTurns()->first()?->ask();
        $receiptAsks = str_contains($receipt, '?');
        $shape = new CommentIsTwoLinesAndOneAsk($lastAsk, askingAllowed: ! $receiptAsks, healed: HealedAreas::for($user));

        try {
            $comment = $this->coach->handle($user, $this->brief($said, $receipt, $log, $lastAsk, $receiptAsks), AnswerDepth::Quick, CoachTurnKind::Comment, $shape, new PlainWordsInChat)->answer;
        } catch (AiUnavailable) {
            return null;
        }

        return $comment === '' ? null : $comment;
    }

    private function brief(string $said, string $receipt, ?ActivityLog $log, ?string $lastAsk, bool $receiptAsks): string
    {
        $rules = array_filter([
            $receiptAsks ? self::ASK_NOTHING : null,
            $lastAsk === null || $receiptAsks ? null : sprintf(self::NOT_THE_LAST_ASK, $lastAsk),
        ]);

        return sprintf(self::BRIEF, $rules === [] ? '' : ' '.implode(' ', $rules))
            ."\n\nThey wrote:\n{$said}\n\nThe receipt:\n{$receipt}"
            .self::besideTheSets($log);
    }

    private static function besideTheSets(?ActivityLog $log): string
    {
        $lines = array_map(static fn (Aside $aside): string => sprintf(
            '- %s%s%s: %s',
            $aside->kind->value,
            $aside->exercise === null ? '' : " about {$aside->exercise}",
            $aside->day === null ? '' : " for {$aside->day->toDateString()}",
            $aside->said,
        ), $log?->asides() ?? []);

        return $lines === [] ? '' : "\n\nBeside the sets they said:\n".implode("\n", $lines);
    }
}
