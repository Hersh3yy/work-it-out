<?php

declare(strict_types=1);

namespace App\Conversation\Answers;

use App\Actions\Goals\RecordGoal;
use App\Goals\GoalOffers;
use App\Goals\GoalReply;
use App\Models\User;

/**
 * "yes" to the talking coach's "Save 5k on Mon 4 Jan 2027 as a goal?": the
 * goal is saved, tied to the message it came from so /undo removes it.
 * Anything but a plain yes goes on down the chain and the offer stays open.
 */
final readonly class GoalOfferAnswer implements AnswerHandler
{
    private const string YES = '/^\s*(yes|yeah|yep|yes please|ja|sure|ok|okay|y|do it|save it)\s*[.!]*\s*$/iu';

    public function __construct(
        private GoalOffers $offers,
        private RecordGoal $record,
    ) {}

    public function handle(User $user, string $text): ?Answer
    {
        $offer = preg_match(self::YES, $text) === 1 ? $this->offers->open($user) : null;

        if ($offer === null) {
            return null;
        }

        $goal = $this->record->handle($user, $offer['log'], $offer['goal']);
        $this->offers->forget($user);

        return new Answer(GoalReply::saved($goal));
    }
}
