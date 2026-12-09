<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Coach\AnswerDepth;
use App\Contracts\Ai\MessageClassifier;
use App\Enums\MessageKind;
use App\Interpretation\Classification;
use App\Interpretation\RuleClassifier;

/**
 * Classify step for tests: the real plain rules first, then a fixed kind
 * instead of the model (workout unless told otherwise).
 */
final class FakeMessageClassifier implements MessageClassifier
{
    use FailsOnRequest;

    /** @var list<string> */
    public array $modelCalls = [];

    public function __construct(
        private MessageKind $modelSays = MessageKind::Workout,
    ) {}

    private ?AnswerDepth $answer = null;

    public function says(MessageKind $kind): self
    {
        $this->modelSays = $kind;

        return $this;
    }

    /** The kind of answer the model read from the message. */
    public function asksFor(?AnswerDepth $answer): self
    {
        $this->answer = $answer;

        return $this;
    }

    public function classify(string $text): Classification
    {
        $byRules = (new RuleClassifier)->classify($text);

        if ($byRules !== null) {
            return $byRules;
        }

        $this->modelCalls[] = $text;

        $this->failIfAsked();

        return new Classification($this->modelSays, 0.9, 'model', $this->answer);
    }
}
