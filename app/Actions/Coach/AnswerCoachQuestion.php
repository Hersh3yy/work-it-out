<?php

declare(strict_types=1);

namespace App\Actions\Coach;

use App\Coach\AnswerDepth;
use App\Coach\CoachBudget;
use App\Coach\Rules\AsksSomethingNew;
use App\Coach\Rules\PlainWordsInChat;
use App\Enums\CoachTurnKind;
use App\Exceptions\AiUnavailable;
use App\Limitations\HealedAreas;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A question for the coach ("30 min, 3 things, go", "foam roller for my
 * back?"): one model call over the person's living context, the answer
 * stored as a coach turn (conversation, never a fact). AnswerDepth sizes the
 * answer: a quick tip, a session plan, or an explanation gets more room. Capped per day and
 * per month (config) so a chatty week cannot drain the AI budget; logging is never capped.
 */
final readonly class AnswerCoachQuestion
{
    public const string DAILY_LIMIT_USED = "That's today's %d coach questions used. Logging still works as usual; ask me again tomorrow.";

    public const string BUDGET_USED = "That's this month's AI budget used. Logging still works as usual; the coach is back on the 1st.";

    public function __construct(
        private TakeCoachTurn $coach,
        private CoachBudget $budget,
    ) {}

    /**
     * @throws AiUnavailable
     */
    public function handle(User $user, string $question, ?AnswerDepth $asked = null): string
    {
        $dailyLimit = (int) config('coach.daily_limit');

        if (RateLimiter::tooManyAttempts(self::todaysQuestions($user), $dailyLimit)) {
            return sprintf(self::DAILY_LIMIT_USED, $dailyLimit);
        }

        if ($this->budget->exhaustedFor($user)) {
            return self::BUDGET_USED;
        }

        $answer = $this->coach->handle($user, $question, $asked ?? AnswerDepth::for($question), CoachTurnKind::Asked, new AsksSomethingNew($user->coachTurns()->first()?->ask(), HealedAreas::for($user)), new PlainWordsInChat)->answer;
        RateLimiter::hit(self::todaysQuestions($user), 86400);

        return $answer;
    }

    /** The coach answered within the follow-up window (config coach.follow_up_minutes). */
    public function isTalkingWith(User $user): bool
    {
        return $user->coachTurns()->where('created_at', '>=', now()->subMinutes((int) config('coach.follow_up_minutes')))->exists();
    }

    public static function todaysQuestions(User $user): string
    {
        return 'coach-questions:'.$user->id.':'.today()->toDateString();
    }
}
