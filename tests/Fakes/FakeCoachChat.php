<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Coach\CoachContext;
use App\Coach\SuggestLevel;
use App\Coach\Talk\CoachTalk;
use App\Contracts\Ai\CoachChat;

/**
 * Talking coach for tests: a fixed reply at a fixed level, every call
 * recorded with the context and prompt it was given, or an outage.
 */
final class FakeCoachChat implements CoachChat
{
    use FailsOnRequest;

    /** @var list<array{context: array<string, mixed>, message: string}> */
    public array $calls = [];

    /**
     * @param  list<string>  $theirExercises
     */
    public function __construct(
        private string $reply = 'Bench is moving well.',
        private SuggestLevel $level = SuggestLevel::Barely,
        private array $theirExercises = [],
        private bool $offerGoal = false,
    ) {}

    public function reply(CoachContext $context, string $message): CoachTalk
    {
        $this->calls[] = ['context' => $context->toArray(), 'message' => $message];

        $this->failIfAsked();

        return new CoachTalk($this->level, $this->theirExercises, $this->reply, $this->offerGoal);
    }

    public function modelName(): ?string
    {
        return 'fake-talking-coach';
    }
}
