<?php

declare(strict_types=1);

namespace App\Actions\Coach;

use App\Ai\Agents\CoachAgent;
use App\Coach\AnswerDepth;
use App\Coach\CoachContext;
use App\Coach\Rules\AnswerRule;
use App\Contracts\Ai\CoachAdvisor;
use App\Enums\CoachTurnKind;
use App\Enums\TrainerPersona;
use App\Exceptions\AiUnavailable;
use App\Models\CoachTurn;
use App\Models\User;
use App\Services\Ai\AiCall;

/**
 * One coach message, in this person's coach's voice, over everything the
 * coach may know, checked by the depth's named rules and the caller's,
 * kept as a coach turn.
 * Shared by a question they asked, the morning message the coach writes
 * first and the comment on a log.
 */
final readonly class TakeCoachTurn
{
    public function __construct(
        private CoachAdvisor $advisor,
        private AiCall $ai,
    ) {}

    /**
     * @throws AiUnavailable
     */
    public function handle(User $user, string $prompt, AnswerDepth $depth, CoachTurnKind $kind, AnswerRule ...$rules): CoachTurn
    {
        $context = CoachContext::for($user);
        $persona = $user->trainer_persona ?? TrainerPersona::LtSurge;
        $answer = $this->ai->run($user, CoachAgent::class, fn (): string => $this->advisor->answer($context, $persona, $prompt, $depth));

        foreach ([...$depth->rules(), ...$rules] as $rule) {
            $answer = $rule->apply($answer);
        }

        return $user->coachTurns()->create([
            'question' => mb_substr($prompt, 0, 2000),
            'answer' => $answer,
            'depth' => $depth->value,
            'kind' => $kind,
            'model' => $this->advisor->modelName(),
        ]);
    }
}
