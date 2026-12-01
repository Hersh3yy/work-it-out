<?php

declare(strict_types=1);

namespace App\Coach\Review;

use App\Coach\AnswerDepth;
use App\Coach\Review\Checks\AsksSomethingNew;
use App\Coach\Review\Checks\LoadComesFromTheirNumbers;
use App\Coach\Review\Checks\NamesOnlyAGoalOnFile;
use App\Coach\Review\Checks\PlanCheck;
use App\Coach\Review\Checks\ReadsYesterdayRight;
use App\Coach\Review\Checks\SparesTheLimitation;
use App\Coach\Review\Checks\StepsUpWhenEarned;
use App\Models\CoachTurn;
use App\Models\User;
use App\Services\Exercises\ExerciseAliases;
use Carbon\CarbonInterface;

/**
 * Every plan the coach wrote for one person beside what was logged after it,
 * with the checks a good plan passes, all in plain code: where the coach
 * reads their numbers wrong, so prompts and reasoning are fixed where they fail.
 */
final readonly class PlanReview
{
    /** @return list<PlanCheck> */
    public static function checks(): array
    {
        return [new ReadsYesterdayRight, new LoadComesFromTheirNumbers, new StepsUpWhenEarned, new SparesTheLimitation, new AsksSomethingNew, new NamesOnlyAGoalOnFile];
    }

    /**
     * @return list<array{turn: int, at: string, kind: string, plan: list<string>, done: list<string>, findings: array<string, string>}>
     */
    public static function since(User $user, CarbonInterface $since): array
    {
        return $user->coachTurns()
            ->where('depth', AnswerDepth::Plan->value)
            ->where('created_at', '>=', $since)
            ->reorder('created_at')
            ->get()
            ->map(static fn (CoachTurn $turn): array => self::row(PlanUnderReview::of($turn)))
            ->values()
            ->all();
    }

    /**
     * @return array{turn: int, at: string, kind: string, plan: list<string>, done: list<string>, findings: array<string, string>}
     */
    private static function row(PlanUnderReview $plan): array
    {
        $findings = [];

        foreach (self::checks() as $check) {
            $finding = $check->finding($plan);

            if ($finding !== null) {
                $findings[$check->name()] = $finding;
            }
        }

        return [
            'turn' => (int) $plan->turn->id,
            'at' => $plan->at->format('D j M H:i'),
            'kind' => $plan->turn->kind->value,
            'plan' => array_map(static fn (PlannedLine $line): string => $line->words(), $plan->lines),
            'done' => array_map(static fn (PlannedLine $line): string => self::done($plan, $line), $plan->lines),
            'findings' => $findings,
        ];
    }

    private static function done(PlanUnderReview $plan, PlannedLine $line): string
    {
        $logged = $plan->loggedAfter($line->exercise);
        $kg = $logged === null ? null : PlanUnderReview::topKg($logged);

        if ($logged === null) {
            return 'not logged';
        }

        $as = ExerciseAliases::key($logged->exercise_name) === ExerciseAliases::key($line->exercise) ? '' : ' as '.$logged->exercise_name;

        return 'done'.$as.($kg === null ? '' : ' at '.PlannedLine::kg($kg));
    }
}
