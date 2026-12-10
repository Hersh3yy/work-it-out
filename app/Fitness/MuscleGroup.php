<?php

declare(strict_types=1);

namespace App\Fitness;

/** The six muscle groups a body-part score is kept for. */
enum MuscleGroup: string
{
    case Chest = 'chest';
    case Back = 'back';
    case Shoulders = 'shoulders';
    case Arms = 'arms';
    case Legs = 'legs';
    case Core = 'core';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** Legs also carry the running and other cardio: their score weighs both. */
    public function countsCardio(): bool
    {
        return $this === self::Legs;
    }
}
