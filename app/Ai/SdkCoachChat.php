<?php

declare(strict_types=1);

namespace App\Ai;

use App\Ai\Agents\TalkingCoachAgent;
use App\Coach\CoachContext;
use App\Coach\Talk\CoachTalk;
use App\Coach\Voices\Guide;
use App\Contracts\Ai\CoachChat;
use App\Exceptions\AiUnavailable;

/**
 * Laravel AI SDK adapter for the CoachChat port, on the coach job's model
 * chain. A reply without a level or words counts as the model being down.
 */
final class SdkCoachChat implements CoachChat
{
    private ?string $usedModel = null;

    /** Telegram's limit is 4096 characters; leave room for the receipt. */
    private const int MAX_CHARS = 3000;

    public function reply(CoachContext $context, string $message): CoachTalk
    {
        $agent = new TalkingCoachAgent(new Guide, $context->toJson());
        $raw = ModelChain::ask(AiJob::Coach, function (?string $provider, ?string $model) use ($agent, $message): array {
            $this->usedModel = $model;

            return $agent->prompt($message, provider: $provider, model: $model)->toArray();
        });
        $talk = CoachTalk::fromArray($raw);

        if ($talk === null) {
            throw AiUnavailable::because(TalkingCoachAgent::class, 'payload missing a level or a reply');
        }

        return new CoachTalk($talk->level, $talk->theirExercises, mb_strimwidth($talk->reply, 0, self::MAX_CHARS, '…'), $talk->offerGoal);
    }

    public function modelName(): ?string
    {
        return $this->usedModel ?? ModelChain::for(AiJob::Coach)[0]['model'];
    }
}
