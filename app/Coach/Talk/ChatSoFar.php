<?php

declare(strict_types=1);

namespace App\Coach\Talk;

use App\Models\ActivityLog;
use App\Models\CoachTurn;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * The conversation so far, oldest first, as the person saw it: their own
 * messages (every log and every question) and every coach message (mornings,
 * answers, comments), within the last hours of config coach.talking. Built
 * from what is already stored, so nothing new is kept. A message that was
 * both a log and a question shows once.
 */
final class ChatSoFar
{
    /**
     * @return list<array{at: string, from: string, said: string}>
     */
    public static function for(User $user): array
    {
        $since = now()->subHours((int) config('coach.talking.hours'));
        $turns = $user->coachTurns()->where('created_at', '>=', $since)->get();

        return collect([...self::theirLogs($user, $since), ...self::theirQuestions($turns), ...self::coachMessages($turns)])
            ->filter(static fn (array $message): bool => trim($message['said']) !== '')
            ->sortBy(static fn (array $message): int => $message['at']->getTimestamp())
            ->unique(static fn (array $message): string => $message['from'].'|'.trim($message['said']))
            ->take(-(int) config('coach.talking.messages'))
            ->map(static fn (array $message): array => [
                'at' => $message['at']->format('D j M H:i'),
                'from' => $message['from'],
                'said' => mb_strimwidth($message['said'], 0, (int) config('coach.context.turn_chars'), '…'),
            ])
            ->values()->all();
    }

    /**
     * @return list<array{at: CarbonInterface, from: string, said: string}>
     */
    private static function theirLogs(User $user, CarbonInterface $since): array
    {
        return $user->activityLogs()->where('created_at', '>=', $since)->get()
            ->map(static fn (ActivityLog $log): array => ['at' => $log->created_at ?? now(), 'from' => 'them', 'said' => $log->raw_message])
            ->values()->all();
    }

    /**
     * A question sits just before its answer.
     *
     * @param  Collection<int, CoachTurn>  $turns
     * @return list<array{at: CarbonInterface, from: string, said: string}>
     */
    private static function theirQuestions(Collection $turns): array
    {
        return $turns->filter(static fn (CoachTurn $turn): bool => $turn->isTheirMessage())
            ->map(static fn (CoachTurn $turn): array => ['at' => ($turn->created_at ?? now())->toImmutable()->subSecond(), 'from' => 'them', 'said' => $turn->question])
            ->values()->all();
    }

    /**
     * @param  Collection<int, CoachTurn>  $turns
     * @return list<array{at: CarbonInterface, from: string, said: string}>
     */
    private static function coachMessages(Collection $turns): array
    {
        return $turns->map(static fn (CoachTurn $turn): array => ['at' => $turn->created_at ?? now(), 'from' => 'coach', 'said' => $turn->answer])
            ->values()->all();
    }
}
