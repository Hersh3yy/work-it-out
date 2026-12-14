<?php

declare(strict_types=1);

namespace App\Conversation\Commands;

use App\Channels\SendPicture;
use App\Coach\LiftBook;
use App\Fitness\LiftLevel;
use App\Fitness\Measures\EstimatedMax;
use App\Models\User;
use App\Services\Exercises\ExerciseAliases;
use App\Visuals\LiftPicture;

/** /lift squat: one lift's estimated one-rep max over the last weeks as a curve, with what the next level takes. */
final readonly class LiftCommand implements ChatCommand
{
    public const string WHICH = 'Which lift? For example /lift squat.';

    private const int DAYS = 56;

    private const int LIFTS_LISTED = 6;

    public function __construct(private SendPicture $picture) {}

    public function names(): array
    {
        return ['lift'];
    }

    public function menuDescription(): string
    {
        return 'One lift\'s estimated max as a curve: /lift squat';
    }

    public function reply(User $user, string $argument = ''): string
    {
        $lift = EstimatedMax::liftNamed($user, $argument);

        if ($lift === null) {
            return $this->choices($user);
        }

        $curve = EstimatedMax::curve($user, $lift, self::DAYS);
        $level = LiftLevel::next($user, $lift);
        $step = collect(LiftBook::for($user))->first(static fn (array $row): bool => ExerciseAliases::key($row['lift']) === ExerciseAliases::key($lift));
        $this->picture->handle($user, LiftPicture::of(
            $lift,
            $curve,
            self::DAYS,
            $level['kg'] ?? null,
            $level === null ? null : $level['member']->label().' level '.$level['level'],
            $step === null ? null : $step['lift'].' '.$step['next'],
        ), $lift.': estimated max');

        return $curve === []
            ? sprintf('No %s with a load in the last %d days.', $lift, self::DAYS)
            : sprintf('%s: about %s kg estimated max now.%s', $lift, self::kg($curve[count($curve) - 1]['kg']), $level === null ? '' : sprintf(' %s level %d at about %s kg.', $level['member']->label(), $level['level'], self::kg($level['kg'])));
    }

    private function choices(User $user): string
    {
        $lifts = array_slice(EstimatedMax::lifts($user, self::DAYS), 0, self::LIFTS_LISTED);

        return $lifts === [] ? self::WHICH : self::WHICH.' Lately: '.implode(', ', array_map(mb_strtolower(...), $lifts)).'.';
    }

    private static function kg(float $kg): string
    {
        return rtrim(rtrim(number_format($kg, 1, '.', ''), '0'), '.');
    }
}
