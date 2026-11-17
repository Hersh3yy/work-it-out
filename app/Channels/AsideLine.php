<?php

declare(strict_types=1);

namespace App\Channels;

use App\Interpretation\Aside;
use App\Interpretation\AsideKind;

/**
 * The receipt's lines for what was said beside the sets, so the person
 * sees it was read: "Squat: light, for mobility; you were on 100 kg before
 * the back issue." and "Tomorrow (Wed 18 Nov): bench press, 1 set of 85 kg."
 * A question is left to the coach.
 */
final class AsideLine
{
    /** "Tomorrow you will do bench press": the day word is said by the line itself. */
    private const string LEADING_DAY = '/^(?:tomorrow|today|tonight|on \w+|next \w+|this \w+|\w+day)\b[:,]?\s*/iu';

    /**
     * What was said about each exercise on one line, every intention on its own.
     *
     * @param  list<Aside>  $asides
     * @return list<string>
     */
    public static function forAll(array $asides): array
    {
        $shown = array_filter($asides, static fn (Aside $aside): bool => $aside->kind->showsInReceipt());
        $intentions = array_filter($shown, static fn (Aside $aside): bool => $aside->kind === AsideKind::Intention);
        $remarks = array_filter($shown, static fn (Aside $aside): bool => $aside->kind !== AsideKind::Intention);
        $lines = [];

        foreach (self::byExercise($remarks) as $exercise => $group) {
            $lines[] = $exercise === '' ? ucfirst(self::sentences($group)) : $exercise.': '.self::sentences($group);
        }

        foreach ($intentions as $intention) {
            $lines[] = ucfirst(self::phrase($intention)).'.';
        }

        return $lines;
    }

    /**
     * Said about one exercise joined with semicolons; an intention names its day.
     *
     * @param  list<Aside>  $group
     */
    private static function sentences(array $group): string
    {
        $parts = array_map(self::phrase(...), $group);

        return rtrim(implode('; ', $parts), '.').'.';
    }

    private static function phrase(Aside $aside): string
    {
        $said = rtrim(trim($aside->said), '.');

        if ($aside->kind !== AsideKind::Intention) {
            return $said;
        }

        return $aside->day === null
            ? 'planned: '.lcfirst($said)
            : self::dayWord($aside).': '.lcfirst((string) preg_replace(self::LEADING_DAY, '', $said));
    }

    /** "tomorrow (Wed 18 Nov)", "Thu 20 Nov"; the day as they said it when it is tomorrow. */
    private static function dayWord(Aside $aside): string
    {
        $date = $aside->day?->format('D j M') ?? '';

        return $aside->day?->isTomorrow() === true ? "tomorrow ({$date})" : $date;
    }

    /**
     * @param  array<int, Aside>  $asides
     * @return array<string, list<Aside>>
     */
    private static function byExercise(array $asides): array
    {
        $groups = [];

        foreach ($asides as $aside) {
            $groups[$aside->exercise ?? ''][] = $aside;
        }

        return $groups;
    }
}
