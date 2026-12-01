<?php

declare(strict_types=1);

namespace App\Conversation\Answers;

use App\Actions\SmartLog\CorrectEntry;
use App\Channels\ReplyComposer;
use App\Interpretation\EntryCorrection;
use App\Models\User;

/**
 * "The run was 5 minutes 3 seconds, 570 metres" while a question about that
 * run is open: the run gets the restated numbers and the question closes.
 * Sent to the reader as a new log, it became a second run beside the first.
 */
final readonly class EntryCorrectionAnswer implements AnswerHandler
{
    public function __construct(
        private OpenQuestions $openQuestions,
        private CorrectEntry $correct,
        private ReplyComposer $replies,
    ) {}

    public function handle(User $user, string $text): ?Answer
    {
        $open = $this->openQuestions->for($user);
        $entry = $open?->is(OpenQuestionKind::ExerciseValue) ? $open->entry() : null;
        $correction = EntryCorrection::from($text);

        if ($open === null || $entry === null || $correction === null || ! $correction->isAbout($entry->exercise_name)) {
            return null;
        }

        $corrected = $this->correct->handle($open->log, $entry, $correction);

        return $corrected === null ? null : new Answer('Updated: '.$this->replies->entry($corrected));
    }
}
