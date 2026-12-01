<?php

declare(strict_types=1);

namespace App\Coach\Rules;

use Carbon\CarbonImmutable;

/**
 * The morning message opens with what plain code says about yesterday
 * (App\Coach\YesterdayLine). Every sentence the model wrote about yesterday
 * or about what was or was not logged is cut, outside the numbered exercise
 * lines: matching each way of saying "not logged" is a losing game, while
 * the subject itself is easy to spot and the app has already said it.
 */
final readonly class MorningOpensWithYesterday implements AnswerRule
{
    private const string ABOUT_LOGGING = '/\b(un)?log(ged|ging)?\b|\b(skipped|missed)\b|\b(last|previous)\s+(session|plan|workout|message)\b/iu';

    public function __construct(private string $yesterdayLine) {}

    public function apply(string $answer): string
    {
        $aboutYesterday = sprintf('/\b(yesterday|last night|%s)\b/iu', CarbonImmutable::yesterday()->format('l'));
        $rest = AnswerLines::cut($answer, static fn (string $line): string => AnswerLines::withoutSentences(
            $line,
            static fn (string $sentence): bool => preg_match($aboutYesterday, $sentence) === 1 || preg_match(self::ABOUT_LOGGING, $sentence) === 1,
        ));

        return $rest === '' ? $this->yesterdayLine : $this->yesterdayLine."\n".$rest;
    }
}
