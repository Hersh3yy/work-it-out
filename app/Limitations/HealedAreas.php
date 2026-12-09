<?php

declare(strict_types=1);

namespace App\Limitations;

use App\Models\Limitation;
use App\Models\User;

/** Body parts with a limitation marked healed and none active there now, as body words. */
final class HealedAreas
{
    /** @return list<string> */
    public static function for(User $user): array
    {
        $active = $user->limitations()->active()->whereNotNull('body_area')->get()->map(static fn (Limitation $l): string => BodyWords::of($l->body_area))->all();

        return $user->limitations()->whereNotNull('resolved_at')->whereNotNull('body_area')->get()
            ->map(static fn (Limitation $l): string => BodyWords::of($l->body_area))
            ->reject(static fn (string $word): bool => in_array($word, $active, true))
            ->unique()->values()->all();
    }
}
