<?php

declare(strict_types=1);

namespace App\Conversation\Commands;

use App\Channels\SendPicture;
use App\Fitness\QualityPower;
use App\Goals\Battle;
use App\Goals\GoalReadiness;
use App\Goals\GoalReply;
use App\Goals\WeekTarget;
use App\Models\Goal;
use App\Models\User;
use App\Visuals\BattlePicture;

/**
 * /goals: each goal in words, and the battles as a picture (game words stay
 * in the picture): the goals ahead and those closed in the last week.
 */
final readonly class GoalsCommand implements ChatCommand
{
    private const int CLOSED_SHOWN_DAYS = 7;

    public function __construct(private SendPicture $picture) {}

    public function names(): array
    {
        return ['goals'];
    }

    public function menuDescription(): string
    {
        return 'Your goals and how ready you are';
    }

    public function reply(User $user, string $argument = ''): string
    {
        $goals = $user->goals()->ahead()->get();
        $week = WeekTarget::for($user);
        $this->picture->handle($user, BattlePicture::of($this->battles($user), $week), 'Your battles');

        if ($goals->isEmpty()) {
            return $week->verdict()."\n".GoalReply::NONE;
        }

        $power = QualityPower::for($user);

        return $week->verdict()."\n".$goals->map(static fn (Goal $goal): string => GoalReply::line(
            $goal,
            $goal->daysLeft() === null ? null : GoalReadiness::for($goal, $power, $goal->daysLeft()),
        ))->implode("\n");
    }

    /** @return list<Battle> */
    private function battles(User $user): array
    {
        $closed = $user->goals()->whereNotNull('target_on')
            ->whereDate('target_on', '<', today()->toDateString())
            ->whereDate('target_on', '>=', today()->subDays(self::CLOSED_SHOWN_DAYS)->toDateString())
            ->orderBy('target_on')->get();
        $ahead = $user->goals()->ahead()->whereNotNull('target_on')->get();

        return $closed->concat($ahead)->map(Battle::of(...))->values()->all();
    }
}
