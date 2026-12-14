<?php

declare(strict_types=1);

namespace App\Contracts\Ai;

use App\Coach\CoachContext;
use App\Coach\Talk\CoachTalk;
use App\Exceptions\AiUnavailable;

/**
 * Port for the talking coach: one reply to the newest message of a
 * conversation, over the person's context with the chat so far in it. The
 * adapter words the reply and says how much it suggested; it stores nothing.
 *
 * @see https://refactoring.guru/design-patterns/adapter
 */
interface CoachChat
{
    /**
     * @throws AiUnavailable
     */
    public function reply(CoachContext $context, string $message): CoachTalk;

    /** The model name stored with each reply. */
    public function modelName(): ?string;
}
