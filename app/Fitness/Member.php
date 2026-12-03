<?php

declare(strict_types=1);

namespace App\Fitness;

use App\Fitness\Measures\CorePower;
use App\Fitness\Measures\EndurancePower;
use App\Fitness\Measures\PowerMeasure;
use App\Fitness\Measures\StrengthPower;

/**
 * The crew: one member per movement (game direction, decision 1; Hiren's
 * starting roster of 3 Dec: squat, hinge, push, pull, run, hold; carry
 * later). Plain names until the creative session names them. Each member
 * measures its power its own way and belongs to a coach's energy (the
 * app's split: lifts to Lt. Surge, run and hold to Shen).
 */
enum Member: string
{
    case Squat = 'squat';
    case Hinge = 'hinge';
    case Push = 'push';
    case Pull = 'pull';
    case Run = 'run';
    case Hold = 'hold';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function pattern(): MovementPattern
    {
        return match ($this) {
            self::Squat => MovementPattern::Squat,
            self::Hinge => MovementPattern::Hinge,
            self::Push => MovementPattern::Push,
            self::Pull => MovementPattern::Pull,
            self::Run => MovementPattern::Run,
            self::Hold => MovementPattern::Core,
        };
    }

    public function energy(): Energy
    {
        return match ($this) {
            self::Squat, self::Hinge, self::Push, self::Pull => Energy::Lift,
            self::Run, self::Hold => Energy::Last,
        };
    }

    /** The exercise whose body parts make this member's HP: a squat today tires the hinge tomorrow through the hip and lower back. */
    public function signatureExercise(): string
    {
        return match ($this) {
            self::Squat => 'Squat',
            self::Hinge => 'Deadlift',
            self::Push => 'Bench Press',
            self::Pull => 'Barbell Row',
            self::Run => 'Run',
            self::Hold => 'Plank',
        };
    }

    public function power(): PowerMeasure
    {
        return match ($this) {
            self::Squat, self::Hinge, self::Push, self::Pull => new StrengthPower($this->pattern()),
            self::Run => new EndurancePower,
            self::Hold => new CorePower,
        };
    }
}
