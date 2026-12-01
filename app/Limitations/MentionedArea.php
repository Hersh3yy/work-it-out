<?php

declare(strict_types=1);

namespace App\Limitations;

use App\Enums\BodyArea;

/**
 * Another body area a limitation message says has an issue, beside the one
 * it is mainly about: "back held up, but the shoulder played up on the
 * press" is an update on the back and a shoulder of its own. Read with one
 * area only, the shoulder once ended up in the back's note and the next
 * plan prescribed pressing.
 */
final readonly class MentionedArea
{
    public const string FIELD = 'other_areas';

    private const int MOST = 3;

    private const int NOTE_LENGTH = 120;

    private function __construct(
        public BodyArea $area,
        public string $note,
    ) {}

    /**
     * The other areas in the reader's facts: known areas only, each once,
     * never the message's main area, at most three.
     *
     * @param  array<string, mixed>  $facts
     * @return list<self>
     */
    public static function allIn(array $facts): array
    {
        $main = BodyArea::tryFrom((string) ($facts['body_area'] ?? ''));
        $areas = [];

        foreach (is_array($facts[self::FIELD] ?? null) ? $facts[self::FIELD] : [] as $item) {
            $mentioned = self::read($item);

            if ($mentioned !== null && $mentioned->area !== $main && ! isset($areas[$mentioned->area->value])) {
                $areas[$mentioned->area->value] = $mentioned;
            }
        }

        return array_slice(array_values($areas), 0, self::MOST);
    }

    /**
     * The facts this area goes through on its own, exactly as a message
     * about only this area would.
     *
     * @return array{is_limitation: bool, body_area: string, candidates: list<string>, severity: null, duration_days: null, started_days_ago: null, note: string}
     */
    public function facts(): array
    {
        return [
            'is_limitation' => true,
            'body_area' => $this->area->value,
            'candidates' => [],
            'severity' => null,
            'duration_days' => null,
            'started_days_ago' => null,
            'note' => $this->note,
        ];
    }

    /** @return array{body_area: string, note: string} */
    public function toArray(): array
    {
        return ['body_area' => $this->area->value, 'note' => $this->note];
    }

    private static function read(mixed $item): ?self
    {
        $area = is_array($item) ? BodyArea::tryFrom((string) ($item['body_area'] ?? '')) : null;

        return $area === null ? null : new self($area, mb_substr(trim((string) ($item['note'] ?? '')), 0, self::NOTE_LENGTH));
    }
}
