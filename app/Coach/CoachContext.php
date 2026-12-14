<?php

declare(strict_types=1);

namespace App\Coach;

use App\Coach\Talk\ChatSoFar;
use App\Coach\Talk\TheirHabits;
use App\Fitness\Quality;
use App\Fitness\WeekFocusChoice;
use App\Interpretation\Aside;
use App\Limitations\ExerciseLoads;
use App\Models\ActivityLog;
use App\Models\CoachTurn;
use App\Models\Limitation;
use App\Models\LimitationUpdate;
use App\Models\User;
use App\Models\WaitingMessage;
use App\Profile\ProfileFacts;
use App\Services\Exercises\ExerciseLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The living context the coach answers from: today (what was logged, what
 * was said about a limitation, what they said they would do today), what
 * plain code computed (ProfileFacts), the written profile notes, the
 * person's own recent messages with the exercises saved from each (sets and
 * loads, worded as their receipts were) and what they said beside the sets,
 * their stated limitations with how each is going and what loads it, and
 * the last few exchanges, each plan marked with whether it was logged
 * afterwards.
 *
 * Everything here is either a stored fact or the person's own words. The
 * model gets nothing else, so it cannot "remember" what it was never told.
 * Size is capped by config/coach.php, not by how long someone has logged.
 */
final readonly class CoachContext
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(private array $data) {}

    public static function for(User $user): self
    {
        $facts = ProfileFacts::for($user)->toArray();
        unset($facts['limitations']);

        return new self([
            'today' => self::today($user),
            'facts' => $facts,
            'profile_notes' => array_column($user->profileVersions()->first()?->notes ?? [], 'text'),
            'limitations' => self::limitations($user),
            'lift_book' => LiftBook::for($user),
            'this_week_leans_on' => self::weekFocus($user),
            'recent_logs' => self::recentLogs($user),
            'recent_exchanges' => self::recentTurns($user),
            'messages_not_handled_yet' => self::waitingMessages($user),
        ]);
    }

    /**
     * The day so far: what was logged, what they said about a limitation,
     * and what they said on an earlier day they would do today.
     *
     * @return array<string, mixed>
     */
    private static function today(User $user): array
    {
        $today = CarbonImmutable::today();
        $lines = app(ExerciseLine::class);
        $logs = $user->activityLogs()->with(['exerciseEntries', 'limitationUpdate'])->whereDate('logged_on', $today)->oldest()->get();

        return [
            'date' => $today->toDateString(),
            'logged' => $logs->reject(static fn (ActivityLog $log): bool => $log->limitationUpdate !== null)
                ->flatMap(static fn (ActivityLog $log): array => $log->exerciseEntries->isEmpty() ? [$log->summary] : $lines->forAll($log->exerciseEntries->sortBy('sort_order')))
                ->values()->all(),
            'said_about_limitations' => $logs->filter(static fn (ActivityLog $log): bool => $log->limitationUpdate !== null)
                ->map(static fn (ActivityLog $log): string => $log->limitationUpdate->note)
                ->values()->all(),
            'planned' => self::plannedFor($user, $today),
        ];
    }

    /**
     * What they said, on an earlier day, they would do on this one: "you said
     * bench 85 today" (an intention aside with this day on it).
     *
     * @return list<array{said_on: string, plan: string}>
     */
    private static function plannedFor(User $user, CarbonImmutable $day): array
    {
        return $user->activityLogs()->whereNotNull('aside')->where('logged_on', '<', $day->toDateString())
            ->where('logged_on', '>=', $day->subDays((int) config('coach.context.planned_days'))->toDateString())
            ->get()
            ->flatMap(static fn (ActivityLog $log): array => array_map(
                static fn (Aside $aside): array => ['said_on' => $log->logged_on->toDateString(), 'plan' => $aside->said],
                array_values(array_filter($log->asides(), static fn (Aside $aside): bool => $aside->isFor($day))),
            ))
            ->values()->all();
    }

    /**
     * The energy they picked for this week (/focus), with its coach and qualities, or null.
     *
     * @return array{focus: string, coach: string, qualities: list<string>}|null
     */
    private static function weekFocus(User $user): ?array
    {
        $energy = WeekFocusChoice::thisWeek($user);

        return $energy === null ? null : [
            'focus' => WeekFocusChoice::words($energy),
            'coach' => $energy->coach()->label(),
            'qualities' => array_map(static fn (Quality $quality): string => $quality->value, $energy->qualities()),
        ];
    }

    /**
     * For the talking coach: the conversation so far and their habits stand
     * in for the last exchanges.
     */
    public static function forTalking(User $user): self
    {
        $data = self::for($user)->data;
        unset($data['recent_exchanges']);

        return new self([...$data, 'their_habits' => TheirHabits::for($user), 'conversation' => ChatSoFar::for($user)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    public function toJson(): string
    {
        return (string) json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function limitations(User $user): array
    {
        return $user->limitations()->active()->with('updates')->latest('started_on')->get()
            ->map(self::limitation(...))
            ->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function limitation(Limitation $limitation): array
    {
        $howItIsGoing = $limitation->updates
            ->take((int) config('coach.context.limitation_updates'))
            ->map(static fn (LimitationUpdate $update): array => ['date' => $update->logged_on->toDateString(), 'said' => $update->note])
            ->values()->all();

        return [
            'area' => $limitation->areaLabel(),
            'what_they_said' => $limitation->note,
            'severity' => $limitation->severity?->value,
            'since' => $limitation->started_on->toDateString(),
            'day' => $limitation->day(),
            'until' => $limitation->expected_until?->toDateString(),
            'red_flags_screen' => $limitation->red_flags ?? 'not answered',
            'how_it_is_going' => $howItIsGoing,
            'exercises_that_load_it' => $limitation->body_area === null ? [] : ExerciseLoads::exercisesLoading($limitation->body_area),
        ];
    }

    /**
     * Newest first, the person's own words, what was saved, and the saved
     * exercises with their sets and loads.
     *
     * @return list<array<string, mixed>>
     */
    private static function recentLogs(User $user): array
    {
        $lines = app(ExerciseLine::class);

        return $user->activityLogs()->with('exerciseEntries')->limit((int) config('coach.context.recent_logs'))->get()
            ->map(static fn (ActivityLog $log): array => self::log($log, $lines))
            ->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function log(ActivityLog $log, ExerciseLine $lines): array
    {
        $chars = (int) config('coach.context.message_chars');

        return array_filter([
            'date' => $log->logged_on->toDateString(),
            'kind' => $log->log_type->value,
            'message' => mb_strimwidth($log->raw_message, 0, $chars, '…'),
            'saved_as' => mb_strimwidth($log->summary, 0, $chars, '…'),
            'exercises' => $lines->forAll($log->exerciseEntries->sortBy('sort_order')),
            'also_said' => array_map(static fn (Aside $aside): string => $aside->kind->value.': '.$aside->said, $log->asides()),
        ], static fn (mixed $value): bool => $value !== []);
    }

    /**
     * Messages kept because the AI was down, so the coach can say they are
     * not saved yet instead of answering as if they never arrived.
     *
     * @return list<array{sent_at: string, message: string}>
     */
    private static function waitingMessages(User $user): array
    {
        return $user->waitingMessages()->waiting()->oldest()->get()
            ->map(static fn (WaitingMessage $w): array => ['sent_at' => $w->created_at->format('Y-m-d H:i'), 'message' => $w->excerpt()])
            ->values()->all();
    }

    /**
     * The last few exchanges within the window, oldest first so they read as
     * a conversation. A morning message and a comment on a log are the
     * coach's own words, never something they asked. A plan says whether it
     * was logged afterwards.
     *
     * @return list<array<string, string>>
     */
    private static function recentTurns(User $user): array
    {
        $turns = $user->coachTurns()
            ->where('created_at', '>=', now()->subHours((int) config('coach.context.turn_hours')))
            ->limit((int) config('coach.context.turns'))
            ->get()
            ->reverse();
        $since = $turns->first()?->created_at;
        $logs = $since === null ? collect() : $user->activityLogs()->with('exerciseEntries')->where('created_at', '>', $since)->get();

        return $turns->map(static fn (CoachTurn $turn): array => self::exchange($turn, $logs))->values()->all();
    }

    /**
     * @param  Collection<int, ActivityLog>  $logsAfterTheFirstTurn
     * @return array<string, string>
     */
    private static function exchange(CoachTurn $turn, Collection $logsAfterTheFirstTurn): array
    {
        $chars = (int) config('coach.context.turn_chars');
        $at = $turn->created_at->format('Y-m-d H:i');
        $answer = mb_strimwidth($turn->answer, 0, $chars, '…');

        $exchange = match (true) {
            $turn->isDaily() => ['at' => $at, 'you_wrote_first' => $answer],
            $turn->isComment() => ['at' => $at, 'you_commented_on_their_log' => $answer],
            default => ['at' => $at, 'they_asked' => mb_strimwidth($turn->question, 0, $chars, '…'), 'you_answered' => $answer],
        };

        return $exchange + array_filter(['logged_afterwards' => self::loggedAfterwards($turn, $logsAfterTheFirstTurn)]);
    }

    /**
     * @param  Collection<int, ActivityLog>  $logs
     */
    private static function loggedAfterwards(CoachTurn $turn, Collection $logs): ?string
    {
        if ($turn->depth !== AnswerDepth::Plan->value && SuggestLevel::tryFrom((string) $turn->depth)?->isAPlan() !== true) {
            return null;
        }

        $names = $logs->where('created_at', '>', $turn->created_at)
            ->flatMap(static fn (ActivityLog $log) => $log->exerciseEntries->pluck('exercise_name'))
            ->all();

        return LoggedAfterwards::verdict($turn->answer, $names);
    }
}
