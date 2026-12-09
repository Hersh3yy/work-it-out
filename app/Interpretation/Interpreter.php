<?php

declare(strict_types=1);

namespace App\Interpretation;

use App\Ai\Agents\ClassifierAgent;
use App\Ai\Agents\LimitationAgent;
use App\Ai\Agents\SmartLogAgent;
use App\Contracts\Ai\LimitationParser;
use App\Contracts\Ai\MessageClassifier;
use App\Contracts\Ai\SmartLogParser;
use App\Enums\MessageKind;
use App\Exceptions\AiUnavailable;
use App\Goals\GoalReader;
use App\Interpretation\Rules\AssistedMachineKgIsHelp;
use App\Interpretation\Rules\BareNumberIsNotBodyWeight;
use App\Interpretation\Rules\BodyweightExerciseNeedsNoWeight;
use App\Interpretation\Rules\CardioTimeAndDistanceAsWritten;
use App\Interpretation\Rules\GoalNeedsADate;
use App\Interpretation\Rules\HandAndCableLoadsStayPerSide;
use App\Interpretation\Rules\InterpretationRule;
use App\Interpretation\Rules\OnlyAskWhatTheLogCanHold;
use App\Interpretation\Rules\PaceGivesTheTime;
use App\Interpretation\Rules\PlatesPerSideMakeTheLoad;
use App\Interpretation\Rules\PoundsAndMilesBecomeMetric;
use App\Interpretation\Rules\RepsTimesSetsHasTwoReadings;
use App\Interpretation\Rules\RoundsCountForEveryExerciseInTheGroup;
use App\Interpretation\Rules\RunSpeedOutsideHumanRangeIsAsked;
use App\Interpretation\Rules\SameLiftInARowIsOneEntry;
use App\Interpretation\Rules\WeightedLiftNeedsSetsAndReps;
use App\Interpretation\Rules\WorkoutNeedsAnExercise;
use App\Limitations\LimitationContext;
use App\Limitations\PainSaid;
use App\Limitations\RedFlags;
use App\Models\User;
use App\Services\Ai\AiCall;

/**
 * Red-flag words first (plain code), then classify, then parse with the
 * parser for that kind (workout facts, or a limitation), then the named
 * rules. Saves nothing: every door (chat, app, `log:parse`) gets the same
 * answer and decides what to do with it.
 *
 * @throws AiUnavailable when the classifier or parser is down
 */
final readonly class Interpreter
{
    public const string NOT_UNDERSTOOD = "I didn't catch a workout or a weight in that. You can text me things like:\n"
        ."bench 3x8 80\n"
        ."ran 5k in 28 min\n"
        ."104.5kg\n"
        .'Or /help for more.';

    public const string COACH_LATER = 'Asking the coaches over chat is coming soon. For now I log workouts and your weight; /help shows how.';

    /** @var list<class-string<InterpretationRule>> in order */
    private const array RULES = [
        BareNumberIsNotBodyWeight::class,
        CardioTimeAndDistanceAsWritten::class,
        OnlyAskWhatTheLogCanHold::class,
        RepsTimesSetsHasTwoReadings::class,
        AssistedMachineKgIsHelp::class,
        BodyweightExerciseNeedsNoWeight::class,
        RoundsCountForEveryExerciseInTheGroup::class,
        PoundsAndMilesBecomeMetric::class,
        HandAndCableLoadsStayPerSide::class,
        PlatesPerSideMakeTheLoad::class,
        PaceGivesTheTime::class,
        RunSpeedOutsideHumanRangeIsAsked::class,
        SameLiftInARowIsOneEntry::class,
        WeightedLiftNeedsSetsAndReps::class,
        WorkoutNeedsAnExercise::class,
        GoalNeedsADate::class,
    ];

    public function __construct(
        private MessageClassifier $classifier,
        private SmartLogParser $parser,
        private LimitationParser $limitations,
        private AiCall $ai,
    ) {}

    public function interpret(User $user, string $text): Interpretation
    {
        if (RedFlags::matches($text)) {
            return new Interpretation(new Classification(MessageKind::GoalOrInfo, 1.0, 'rules'), reply: RedFlags::REPLY);
        }

        $classification = $this->ai->run($user, ClassifierAgent::class, fn (): Classification => $this->classifier->classify($text));
        $limitations = LimitationContext::for($user);

        if ($classification->kind === MessageKind::Unknown) {
            $facts = $limitations->hasActive() ? $this->limitationFacts($user, $text, $limitations) : null;

            return $facts !== null && $facts['is_limitation']
                ? new Interpretation($classification, limitation: $facts)
                : new Interpretation($classification, reply: self::NOT_UNDERSTOOD);
        }

        if ($classification->kind === MessageKind::CoachQuestion) {
            $facts = PainSaid::in($text) ? $this->limitationFacts($user, $text, $limitations) : null;

            return $facts !== null && $facts['is_limitation']
                ? new Interpretation($classification, limitation: $facts)
                : new Interpretation($classification, reply: self::COACH_LATER);
        }

        if (! $classification->kind->isLoggable()) {
            return new Interpretation($classification, reply: self::NOT_UNDERSTOOD);
        }

        if ($classification->kind === MessageKind::GoalOrInfo) {
            $facts = $this->limitationFacts($user, $text, $limitations);

            if ($facts['is_limitation']) {
                return new Interpretation($classification, limitation: $facts);
            }
        }

        $parsed = $classification->kind === MessageKind::BodyWeight && $classification->decidedBy === 'rules'
            ? self::weightFromRules($text)
            : $this->ai->run($user, SmartLogAgent::class, fn (): array => $this->parser->parse($user, $text));

        $goal = $classification->kind === MessageKind::GoalOrInfo ? GoalReader::read($text) : null;

        if ($goal !== null) {
            $parsed['goal'] = $goal->toArray();
        }

        foreach (self::RULES as $rule) {
            $result = app($rule)->apply($text, $parsed);
            $parsed = $result->parsed;

            if ($result->stopReply !== null) {
                return new Interpretation($classification, $parsed, $result->stopReply);
            }
        }

        $alsoAbout = $classification->kind === MessageKind::Workout && $limitations->isMentionedIn($text)
            ? $this->limitationFacts($user, $text, $limitations)
            : null;

        return new Interpretation($classification, $parsed, limitation: $alsoAbout !== null && $alsoAbout['is_limitation'] ? $alsoAbout : null);
    }

    /**
     * @return array<string, mixed>
     */
    private function limitationFacts(User $user, string $text, LimitationContext $context): array
    {
        return $this->ai->run($user, LimitationAgent::class, fn (): array => $this->limitations->parse($text, $context->toArray()));
    }

    /**
     * "104.5kg" needs no model: the number is the weight.
     *
     * @return array<string, mixed>
     */
    private static function weightFromRules(string $text): array
    {
        preg_match('/\d{2,3}(?:[.,]\d+)?/', $text, $m);
        $kg = (float) str_replace(',', '.', $m[0] ?? '0');

        return [
            'log_type' => 'biometrics',
            'summary' => sprintf('Weight %s kg', rtrim(rtrim(number_format($kg, 2, '.', ''), '0'), '.')),
            'weight_kg_stat' => $kg,
            'exercises' => [],
            'questions' => [],
        ];
    }
}
