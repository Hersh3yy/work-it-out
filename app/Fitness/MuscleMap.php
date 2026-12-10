<?php

declare(strict_types=1);

namespace App\Fitness;

/**
 * Which muscle groups an exercise trains, and how much one of its sets
 * counts for each: 1 for the muscles it mainly works, 0.5 for the helpers
 * ("fractional" set counting, config fitness.muscles). Read from the name
 * in plain code, most specific first, so a tricep pulldown is arms and a
 * leg curl is legs. The catalogue's word matching is too loose for this.
 */
final class MuscleMap
{
    private const float MAIN = 1.0;

    private const float HELPER = 0.5;

    /** @var list<array{0: string, 1: array<string, string>}> pattern => group => main|helper, first match wins */
    private const array RULES = [
        ['/\b(tricep|triceps|skull ?crusher|pushdown|kickback)/', ['arms' => 'main']],
        ['/\b(leg|hamstring|lying|prone|seated leg) curls?\b/', ['legs' => 'main']],
        ['/\bcurls?\b/', ['arms' => 'main']],
        ['/\b(straight[- ]arm pulldown|pullover)/', ['back' => 'main']],
        ['/\b(face pull|rear delt|reverse fly)/', ['shoulders' => 'main', 'back' => 'helper']],
        ['/\b(lateral raise|front raise|upright row)/', ['shoulders' => 'main']],
        ['/\b(pulldown|pull[- ]?ups?|chin[- ]?ups?|rows?)\b/', ['back' => 'main', 'arms' => 'helper']],
        ['/\b(fly|flye|flyes|crossover|pec deck)\b/', ['chest' => 'main', 'shoulders' => 'helper']],
        ['/\b(overhead press|shoulder press|military press|arnold press)\b/', ['shoulders' => 'main', 'arms' => 'helper']],
        ['/\b(bench|chest press|push[- ]?ups?|pushups|dips?|supine press|floor press)\b/', ['chest' => 'main', 'shoulders' => 'helper', 'arms' => 'helper']],
        ['/\b(romanian|rdl|deadlift|good morning|hip thrust|swing|clean)\b/', ['legs' => 'main', 'back' => 'helper', 'core' => 'helper']],
        ['/\b(leg extension|calf raise|calf)\b/', ['legs' => 'main']],
        ['/\b(squat|lunge|leg press|step[- ]?ups?|split squat)\b/', ['legs' => 'main', 'core' => 'helper']],
        ['/\b(plank|hollow|dead bug|pallof|sit[- ]?ups?|crunch|rollout|leg raises?|knee raises?|abs?)\b/', ['core' => 'main']],
    ];

    /** @return array<string, float> muscle group => share of one set */
    public static function for(string $exercise): array
    {
        $name = mb_strtolower($exercise);

        foreach (self::RULES as [$pattern, $groups]) {
            if (preg_match($pattern, $name) === 1) {
                return array_map(static fn (string $role): float => $role === 'main' ? (float) config('fitness.muscles.main_set', self::MAIN) : (float) config('fitness.muscles.helper_set', self::HELPER), $groups);
            }
        }

        return [];
    }
}
