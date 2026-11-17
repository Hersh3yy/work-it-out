<?php

declare(strict_types=1);

namespace App\Interpretation;

use Carbon\CarbonImmutable;

/**
 * One thing the person said beside the sets: its kind, their words in a
 * few words, the exercise it is about when it is about one, and the day
 * when an intention names one. Kept on the log so the receipt, the coach
 * and a later day's plan can read it back.
 */
final readonly class Aside
{
    private const int MAX_PER_LOG = 6;

    private const int MAX_CHARS = 200;

    public function __construct(
        public AsideKind $kind,
        public string $said,
        public ?string $exercise = null,
        public ?CarbonImmutable $day = null,
    ) {}

    /**
     * The reader's items, typed and capped; an item without a known kind
     * or without words is dropped.
     *
     * @return list<self>
     */
    public static function fromPayload(mixed $items): array
    {
        $asides = [];

        foreach (is_array($items) ? $items : [] as $item) {
            $aside = is_array($item) ? self::fromItem($item) : null;

            if ($aside !== null) {
                $asides[] = $aside;
            }
        }

        return array_slice($asides, 0, self::MAX_PER_LOG);
    }

    /**
     * @param  list<self>  $asides
     * @return list<array<string, mixed>>
     */
    public static function toArrays(array $asides): array
    {
        return array_map(static fn (self $aside): array => $aside->toArray(), $asides);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'said' => $this->said,
            'exercise' => $this->exercise,
            'day' => $this->day?->toDateString(),
        ];
    }

    public function isFor(CarbonImmutable $day): bool
    {
        return $this->kind === AsideKind::Intention && $this->day?->isSameDay($day) === true;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private static function fromItem(array $item): ?self
    {
        $kind = AsideKind::tryFrom((string) ($item['kind'] ?? ''));
        $said = trim((string) ($item['said'] ?? ''));

        if ($kind === null || $said === '') {
            return null;
        }

        $exercise = trim((string) ($item['exercise'] ?? ''));
        $day = (string) ($item['day'] ?? '');

        return new self(
            $kind,
            mb_substr($said, 0, self::MAX_CHARS),
            $exercise === '' ? null : mb_substr($exercise, 0, 100),
            preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) ? CarbonImmutable::createFromFormat('!Y-m-d', $day) ?: null : null,
        );
    }
}
