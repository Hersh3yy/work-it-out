<?php

declare(strict_types=1);

namespace App\Coach\Talk;

use App\Coach\SuggestLevel;

/** One reply from the talking coach: how much it chose to suggest, what they named, the words (none after a log it has nothing to add to), and whether to offer the goal it heard. */
final readonly class CoachTalk
{
    /**
     * @param  list<string>  $theirExercises
     */
    public function __construct(
        public SuggestLevel $level,
        public array $theirExercises,
        public string $reply,
        public bool $offerGoal,
    ) {}

    /**
     * @param  array<string, mixed>  $raw
     */
    public static function fromArray(array $raw): ?self
    {
        $level = SuggestLevel::tryFrom((string) ($raw['suggest'] ?? ''));
        $reply = trim((string) ($raw['reply'] ?? ''));

        if ($level === null || ($reply === '' && $level !== SuggestLevel::Barely)) {
            return null;
        }

        $theirs = is_array($raw['their_exercises'] ?? null) ? $raw['their_exercises'] : [];

        return new self($level, array_values(array_filter(array_map(strval(...), $theirs))), $reply, ($raw['offer_goal'] ?? false) === true);
    }
}
