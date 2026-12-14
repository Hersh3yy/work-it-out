<?php

declare(strict_types=1);

namespace App\Goals;

use App\Fitness\Member;

/**
 * Which crew members a sport calls on (Hiren, 14 Dec: "snowboarding later
 * today is a battle, i need to train my pokemon to be ready"): the
 * movements that carry it, by its word. A sport not listed calls on run and hold.
 */
final class SportCrew
{
    /** @var array<string, list<Member>> the sport's word => the members it calls on, most specific first */
    private const array CALLS_ON = [
        'snowboard' => [Member::Squat, Member::Hinge, Member::Hold],
        'ski' => [Member::Squat, Member::Hinge, Member::Hold],
        'surf' => [Member::Pull, Member::Squat, Member::Hold],
        'padel' => [Member::Push, Member::Run, Member::Hold],
        'tennis' => [Member::Push, Member::Run, Member::Hold],
        'squash' => [Member::Push, Member::Run, Member::Hold],
        'badminton' => [Member::Push, Member::Run, Member::Hold],
        'climb' => [Member::Pull, Member::Hold],
        'boulder' => [Member::Pull, Member::Hold],
        'football' => [Member::Run, Member::Squat],
        'soccer' => [Member::Run, Member::Squat],
        'basketball' => [Member::Run, Member::Squat],
        'hockey' => [Member::Run, Member::Squat, Member::Hold],
        'rugby' => [Member::Run, Member::Squat, Member::Push],
        'boxing' => [Member::Push, Member::Run, Member::Hold],
        'swim' => [Member::Pull, Member::Run],
    ];

    private const array ANY_SPORT = [Member::Run, Member::Hold];

    /** @return list<string> the words that name a sport */
    public static function words(): array
    {
        return array_keys(self::CALLS_ON);
    }

    /** @return list<Member> */
    public static function for(string $sport): array
    {
        $sport = mb_strtolower($sport);

        foreach (self::CALLS_ON as $word => $members) {
            if (str_contains($sport, $word)) {
                return $members;
            }
        }

        return self::ANY_SPORT;
    }
}
