<?php

declare(strict_types=1);

namespace App\Interpretation\Rules;

use App\Actions\SmartLog\AnswerOpenQuestion;

/**
 * The reader once asked "What was the pace per km?" on runs that already had
 * a time and a distance, under a field no answer can fill. A question stays
 * only when its answer has a place in the log and that place is still empty
 * (a set without its own value takes the exercise's, as the writer does);
 * the rest would hold the log open for nothing.
 */
final class OnlyAskWhatTheLogCanHold implements InterpretationRule
{
    public function apply(string $text, array $parsed): RuleResult
    {
        $parsed['questions'] = array_values(array_filter(
            $parsed['questions'] ?? [],
            static fn (array $question): bool => self::asksForAnEmptyField($question, $parsed['exercises'] ?? []),
        ));

        return RuleResult::continue($parsed);
    }

    /**
     * @param  array<string, mixed>  $question
     * @param  array<int, array<string, mixed>>  $exercises
     */
    private static function asksForAnEmptyField(array $question, array $exercises): bool
    {
        if (! preg_match(AnswerOpenQuestion::ANSWERABLE_FIELD, (string) ($question['field'] ?? ''), $target)) {
            return false;
        }

        [, $index, $set, $column] = $target;
        $exercise = $exercises[(int) $index] ?? null;

        if ($exercise === null) {
            return false;
        }

        $setValue = $set === '' ? null : ($exercise['set_list'][(int) $set][$column] ?? null);

        return ($setValue ?? $exercise[$column] ?? null) === null;
    }
}
