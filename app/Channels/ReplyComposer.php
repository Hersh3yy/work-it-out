<?php

declare(strict_types=1);

namespace App\Channels;

use App\Actions\SmartLog\SmartLogResult;
use App\Enums\LogType;
use App\Fitness\Measures\EstimatedMax;
use App\Models\ExerciseEntry;
use App\Services\Exercises\ExerciseLine;

/**
 * Plain-text chat replies: the receipt for a log (what was saved, what was
 * read beside the sets, what it trained, the one open question) and one
 * line per entry.
 */
final readonly class ReplyComposer
{
    public function __construct(private ExerciseLine $lines) {}

    public function receipt(SmartLogResult $result): string
    {
        $log = $result->log;

        $lines = [match ($log->log_type) {
            LogType::Workout => ($result->addedToExisting ? "Added to today's session: " : 'Logged: ')
                .($result->entries === [] ? $log->summary : $this->entries($result->entries)),
            LogType::Biometrics => $result->weight !== null
                ? 'Logged weight: '.ExerciseLine::number($result->weight->weight_kg).' kg'
                : 'Noted: '.$log->summary,
            default => 'Noted: '.$log->summary,
        }];

        $lines = [...$lines, ...AsideLine::forAll($log->asides())];

        if ($log->log_type === LogType::Workout) {
            $lines[] = ExerciseLine::trained($result->entries);
            $lines = [...$lines, ...self::newBests($result->entries)];
        }

        foreach ($log->questions ?? [] as $question) {
            $lines[] = $question['question'];
        }

        return implode("\n", array_filter($lines));
    }

    public function entry(ExerciseEntry $entry): string
    {
        return $this->lines->for($entry);
    }

    /**
     * Several exercises in order, a superset or circuit as one line.
     *
     * @param  iterable<ExerciseEntry>  $entries
     */
    public function entries(iterable $entries): string
    {
        return implode(', ', $this->lines->forAll($entries));
    }

    /**
     * A lift whose estimated max beats every earlier log of it (never the
     * first log of a lift: that is a start, not a best).
     *
     * @param  list<ExerciseEntry>  $entries
     * @return list<string>
     */
    private static function newBests(array $entries): array
    {
        return array_values(array_filter(array_map(static function (ExerciseEntry $entry): ?string {
            $now = EstimatedMax::ofEntry($entry);
            $before = $now === null ? null : EstimatedMax::bestBefore($entry);

            return $before === null || $now <= $before ? null : sprintf('New best: %s, estimated max about %s kg (was %s).', $entry->exercise_name, ExerciseLine::number($now), ExerciseLine::number($before));
        }, $entries)));
    }
}
