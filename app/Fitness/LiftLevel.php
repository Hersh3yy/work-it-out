<?php

declare(strict_types=1);

namespace App\Fitness;

use App\Models\User;
use App\Services\Exercises\ExerciseAliases;

/**
 * The kg of estimated one-rep max a lift's crew member needs for its next
 * level: the next tenth of the lift's strength standard times his body
 * weight, from the level last announced (users.crew_levels). Only the main
 * lifts with a standard (config fitness.power.strength_standards) have one.
 */
final class LiftLevel
{
    private const int LEVELS_PER_STANDARD = 10;

    /** @return array{member: Member, level: int, kg: float}|null */
    public static function next(User $user, string $lift): ?array
    {
        $standard = self::standard($lift);
        $member = self::member($lift);
        $bodyWeight = $user->bodyWeightLogs()->latest('logged_at')->value('weight_kg');

        if ($standard === null || $member === null || $bodyWeight === null) {
            return null;
        }

        $level = (int) ($user->crew_levels[$member->value] ?? 0) + 1;

        return ['member' => $member, 'level' => $level, 'kg' => round($level / self::LEVELS_PER_STANDARD * $standard * (float) $bodyWeight, 1)];
    }

    private static function standard(string $lift): ?float
    {
        foreach (config('fitness.power.strength_standards') as $name => $standard) {
            if (ExerciseAliases::key($name) === ExerciseAliases::key($lift)) {
                return (float) $standard;
            }
        }

        return null;
    }

    private static function member(string $lift): ?Member
    {
        $pattern = ExerciseCatalogue::renaming($lift)?->pattern;

        return $pattern === null ? null : array_find(Member::cases(), static fn (Member $member): bool => $member->pattern() === $pattern);
    }
}
