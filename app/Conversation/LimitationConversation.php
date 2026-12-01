<?php

declare(strict_types=1);

namespace App\Conversation;

use App\Actions\Limitations\RecordLimitation;
use App\Actions\Limitations\RecordLimitationUpdate;
use App\Enums\LogSource;
use App\Limitations\ExistingLimitation;
use App\Limitations\MentionedArea;
use App\Limitations\RedFlagScreen;
use App\Models\ActivityLog;
use App\Models\Limitation;
use App\Models\User;

/**
 * What the bot says when someone tells it about an injury: a new limitation
 * with its follow-up question, or an update on one it already knows, for
 * every body area the message names.
 */
final readonly class LimitationConversation
{
    public function __construct(
        private RecordLimitation $recordLimitation,
        private RecordLimitationUpdate $recordUpdate,
    ) {}

    /**
     * Every area the message names: an update on each one on file, then a
     * new limitation for each one that is not, the message's main area last.
     * A new limitation asks a question, and only the one asked last is the
     * open question a "1" or a "no" answers, so it must also be read last.
     * Which areas are on file is settled before anything is written.
     *
     * @param  array<string, mixed>  $facts  from the LimitationParser
     */
    public function reply(User $user, string $text, array $facts, LogSource $source): string
    {
        $areas = [...array_map(static fn (MentionedArea $other): array => $other->facts(), MentionedArea::allIn($facts)), $facts];
        [$onFile, $new] = $this->onFileAndNew($user, $areas);

        return implode("\n\n", [
            ...array_map(fn (array $update): string => $this->noteUpdate($update[0], $text, $update[1], $source), $onFile),
            ...array_map(fn (array $areaFacts): string => $this->noteNew($user, $text, $areaFacts, $source), $new),
        ]);
    }

    /**
     * The areas with a limitation on file, each limitation once, and the rest.
     *
     * @param  list<array<string, mixed>>  $areas
     * @return array{0: list<array{0: Limitation, 1: array<string, mixed>}>, 1: list<array<string, mixed>>}
     */
    private function onFileAndNew(User $user, array $areas): array
    {
        $onFile = [];
        $new = [];

        foreach ($areas as $areaFacts) {
            $existing = ExistingLimitation::for($user, $areaFacts);

            if ($existing === null) {
                $new[] = $areaFacts;
            } else {
                $onFile[$existing->id] ??= [$existing, $areaFacts];
            }
        }

        return [array_values($onFile), $new];
    }

    /**
     * A workout message that also says how a known limitation is going: the
     * update hangs off the workout's log. A new injury inside a workout
     * message is not started from here; they can tell it on its own.
     *
     * @param  array<string, mixed>  $facts  from the LimitationParser
     */
    public function noteOnLog(User $user, string $text, array $facts, LogSource $source, ActivityLog $log): ?string
    {
        $existing = ExistingLimitation::for($user, $facts);

        if ($existing === null) {
            return null;
        }

        $this->recordUpdate->handle($existing, $text, $facts, $source, $log);

        return 'Noted for your '.$existing->areaLabel().' too, day '.$existing->day().'.';
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function noteNew(User $user, string $text, array $facts, LogSource $source): string
    {
        $limitation = $this->recordLimitation->handle($user, $text, $facts, $source);
        $question = $limitation->activityLog->questions[0];

        return $question['field'] === RedFlagScreen::FIELD
            ? 'Noted: '.$limitation->describe().".\n\n".$question['question']
            : $question['question'];
    }

    /**
     * @param  array<string, mixed>  $facts
     */
    private function noteUpdate(Limitation $limitation, string $text, array $facts, LogSource $source): string
    {
        $this->recordUpdate->handle($limitation, $text, $facts, $source);
        $until = $limitation->expected_until === null ? '' : ', until '.$limitation->expected_until->format('j M');

        return 'Noted for your '.$limitation->areaLabel().', day '.$limitation->day().$until.'. Say /better when it has healed.';
    }
}
