<?php

declare(strict_types=1);

namespace App\Conversation\Answers;

use App\Actions\SmartLog\AnswerOpenQuestion;
use App\Channels\ReplyComposer;
use App\Models\User;

/**
 * "You have the distance and the time, that is the pace": the person says
 * the app can work the asked value out from what is saved. The question
 * closes and the reply shows what is on file. Sent to the reader instead,
 * the message logged nothing and the question stayed open.
 */
final readonly class AlreadyInTheLogAnswer implements AnswerHandler
{
    private const string VALUE = '(?:the |my )?(?:distance|time|duration|pace|numbers|data|answer)';

    private const array CLAUSES = [
        'you (?:already )?(?:have|know|got) (?:all )?'.self::VALUE.'(?: and '.self::VALUE.')?',
        '(?:that|this|it|which)(?:[\'’]s| is| gives(?: you)?) '.self::VALUE,
        '(?:you can |just |please )?(?:work|figure) (?:it|that) out(?: yourself| from that)?',
        '(?:you can |just |please )?(?:calculate|compute) (?:it|that)(?: yourself| from that)?',
        '(?:you can |just )?do the (?:math|maths|sum)',
    ];

    public function __construct(
        private OpenQuestions $openQuestions,
        private AnswerOpenQuestion $answers,
        private ReplyComposer $replies,
    ) {}

    public function handle(User $user, string $text): ?Answer
    {
        $open = $this->openQuestions->for($user);
        $entry = $open?->is(OpenQuestionKind::ExerciseValue) ? $open->entry() : null;

        if ($open === null || $entry === null || ! self::onlySaysItIsThere($text)) {
            return null;
        }

        $this->answers->skip($open->log);

        return new Answer('Right, no need to ask then: '.$this->replies->entry($entry));
    }

    private static function onlySaysItIsThere(string $text): bool
    {
        $clause = '(?:'.implode('|', self::CLAUSES).')';

        return preg_match('/^'.$clause.'(?:\s*[,.;!]*\s*(?:so |and )?'.$clause.')*$/u', mb_strtolower(trim($text, " \t\n\r.!"))) === 1;
    }
}
