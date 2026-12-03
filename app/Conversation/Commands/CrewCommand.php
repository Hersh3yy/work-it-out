<?php

declare(strict_types=1);

namespace App\Conversation\Commands;

use App\Channels\SendPicture;
use App\Fitness\Crew;
use App\Fitness\Member;
use App\Fitness\MemberStory;
use App\Fitness\WeekFocusChoice;
use App\Models\User;
use App\Visuals\CrewPicture;

/**
 * /crew: the roster as a picture; /crew squat: that member's card. The line
 * after it says the same in plain words, as the chat stays plain.
 */
final readonly class CrewCommand implements ChatCommand
{
    public function __construct(private SendPicture $picture) {}

    public function names(): array
    {
        return ['crew'];
    }

    public function menuDescription(): string
    {
        return 'Your movements as a crew, or one of them: /crew squat';
    }

    public function reply(User $user, string $argument = ''): string
    {
        $crew = Crew::for($user);
        $member = Member::tryFrom(mb_strtolower(trim($argument)));

        if ($member === null) {
            $this->picture->handle($user, CrewPicture::roster($crew, self::focus($user)), 'Your crew');

            return $argument === ''
                ? 'Your movements, each with its level (it only goes up) and how fresh it is today. Send /crew squat for one of them.'
                : 'The crew is squat, hinge, push, pull, run and hold. Here is all of it.';
        }

        $row = collect($crew)->firstWhere('member', $member->value);
        $lines = MemberStory::lines($user, $row);
        $this->picture->handle($user, CrewPicture::member($row, $lines), $member->label());

        return implode("\n", $lines);
    }

    /** The week's pick in game words, for the picture. */
    private static function focus(User $user): ?string
    {
        $energy = WeekFocusChoice::thisWeek($user);

        return $energy === null ? null : sprintf('Talent point: %s, %s leads', WeekFocusChoice::words($energy), $energy->coach()->label());
    }
}
