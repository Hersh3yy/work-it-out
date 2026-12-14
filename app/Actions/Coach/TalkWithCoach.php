<?php

declare(strict_types=1);

namespace App\Actions\Coach;

use App\Ai\Agents\TalkingCoachAgent;
use App\Coach\CoachBudget;
use App\Coach\CoachContext;
use App\Coach\Rules\AnswerRule;
use App\Coach\Rules\AsksSomethingNew;
use App\Coach\Rules\PlainWordsInChat;
use App\Coach\SuggestLevel;
use App\Contracts\Ai\CoachChat;
use App\Enums\CoachTurnKind;
use App\Exceptions\AiUnavailable;
use App\Goals\GoalOffers;
use App\Goals\GoalReading;
use App\Limitations\HealedAreas;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Ai\AiCall;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The talking coach's turn on any message: one model call over the context
 * with the chat so far, which first decides how much to suggest; the level's
 * named checks, kept as a talk turn. A goal it heard is offered, never saved.
 * The daily cap counts every turn that suggested something; a reply to a
 * plain log is never capped. Over the monthly budget a log gets its receipt
 * alone.
 */
final readonly class TalkWithCoach
{
    public function __construct(
        private CoachChat $chat,
        private AiCall $ai,
        private CoachBudget $budget,
        private GoalOffers $offers,
    ) {}

    /**
     * The coach's words, or null when there are none to add after a receipt.
     *
     * @throws AiUnavailable
     */
    public function handle(User $user, string $said, string $receipt = '', ?ActivityLog $log = null, ?GoalReading $goalHeard = null): ?string
    {
        $limit = (int) config('coach.daily_limit');
        $capped = RateLimiter::tooManyAttempts(AnswerCoachQuestion::todaysQuestions($user), $limit);

        if ($this->budget->exhaustedFor($user) || ($capped && $log === null)) {
            return $log !== null ? null : ($capped ? sprintf(AnswerCoachQuestion::DAILY_LIMIT_USED, $limit) : AnswerCoachQuestion::BUDGET_USED);
        }

        $lastAsk = $user->coachTurns()->first()?->ask();
        $context = CoachContext::forTalking($user);
        $talk = $this->ai->run($user, TalkingCoachAgent::class, fn () => $this->chat->reply($context, self::prompt($said, $receipt, $goalHeard)));
        $rules = [...$talk->level->rules($talk->theirExercises), new AsksSomethingNew($lastAsk, HealedAreas::for($user)), new PlainWordsInChat];
        $reply = trim(array_reduce($rules, static fn (string $answer, AnswerRule $rule): string => $rule->apply($answer), $talk->reply));

        $user->coachTurns()->create([
            'question' => mb_substr($said, 0, 2000),
            'answer' => $reply,
            'depth' => $talk->level->value,
            'kind' => CoachTurnKind::Talk,
            'model' => $this->chat->modelName(),
        ]);

        if ($talk->level !== SuggestLevel::Barely) {
            RateLimiter::hit(AnswerCoachQuestion::todaysQuestions($user), 86400);
        }

        $offer = $talk->offerGoal && $log !== null && $goalHeard?->targetOn !== null ? $this->offers->offer($user, $log, $goalHeard) : null;
        $words = implode("\n\n", array_filter([$reply, $offer]));

        return $words === '' ? null : $words;
    }

    /** Whether the coach spoke within the follow-up window, so a short reply ("and legs?") is still for it. */
    public function isTalkingWith(User $user): bool
    {
        return $user->coachTurns()->where('created_at', '>=', now()->subMinutes((int) config('coach.follow_up_minutes')))->exists();
    }

    private static function prompt(string $said, string $receipt, ?GoalReading $goalHeard): string
    {
        return "They wrote:\n{$said}"
            .($receipt === '' ? '' : "\n\nThe app already replied with this receipt (never repeat it):\n{$receipt}")
            .($goalHeard === null ? '' : sprintf("\n\nGoal heard (not saved): %s, %s, %s", $goalHeard->name, $goalHeard->kind->value, $goalHeard->targetOn?->format('D j M Y') ?? 'no day'));
    }
}
