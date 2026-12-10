<?php

declare(strict_types=1);

namespace App\Conversation\Commands;

use App\Channels\SendPicture;
use App\Fitness\MuscleScores;
use App\Models\User;
use App\Visuals\BodyPicture;

/** /body: the muscle groups of the last week as a picture, and in one line the most and the least worked. */
final readonly class BodyCommand implements ChatCommand
{
    public function __construct(private SendPicture $picture) {}

    public function names(): array
    {
        return ['body'];
    }

    public function menuDescription(): string
    {
        return 'Your muscle groups this week as a picture';
    }

    public function reply(User $user, string $argument = ''): string
    {
        $scores = MuscleScores::for($user);
        $this->picture->handle($user, BodyPicture::of($scores), 'Your body this week');
        usort($scores, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);
        $most = $scores[0];
        $lowest = $scores[count($scores) - 1]['score'];
        $least = implode(', ', array_map(static fn (array $row): string => mb_strtolower($row['label']), array_filter($scores, static fn (array $row): bool => $row['score'] === $lowest)));

        return match (true) {
            $most['score'] === 0 => 'No hard sets in the last 7 days yet.',
            $lowest === 0 => sprintf('Most work this week: %s. Nothing yet for %s.', mb_strtolower($most['label']), $least),
            default => sprintf('Most work this week: %s. Least: %s.', mb_strtolower($most['label']), $least),
        };
    }
}
