<?php

declare(strict_types=1);

namespace App\Actions\SmartLog;

use App\Events\LogRecorded;
use App\Interpretation\EntryCorrection;
use App\Models\ActivityLog;
use App\Models\ExerciseEntry;
use Illuminate\Support\Facades\DB;

/**
 * Replaces a saved exercise's time or distance with the ones the person
 * restated, and closes the question the log was waiting on, so a correction
 * never becomes a second entry beside the first.
 */
final readonly class CorrectEntry
{
    /**
     * The corrected entry, or null for an entry of several sets: "the run was
     * 25 min" says nothing about how 8x400 m splits over its sets.
     */
    public function handle(ActivityLog $log, ExerciseEntry $entry, EntryCorrection $correction): ?ExerciseEntry
    {
        if ($entry->setRows()->count() > 1) {
            return null;
        }

        DB::transaction(static function () use ($log, $entry, $correction): void {
            $entry->update($correction->values);
            $entry->setRows()->update($correction->values);
            $log->update(['questions' => null]);
        });

        LogRecorded::dispatch($log);

        return $entry;
    }
}
