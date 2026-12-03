<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Channels\SendPicture;
use App\Fitness\Crew;
use App\Fitness\MemberStory;
use App\Models\User;
use App\Visuals\CrewPicture;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * After a log: a level-up card for every crew member whose level rose since
 * the last announcement. The first run only remembers the levels, so a
 * deploy does not send six cards at once. Safe to run twice.
 */
final class AnnouncePromotions implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly User $user) {}

    public function handle(SendPicture $picture): void
    {
        $crew = Crew::for($this->user);
        $levels = array_column($crew, 'level', 'member');
        $announced = $this->user->crew_levels;

        if ($announced !== null) {
            foreach ($crew as $member) {
                $from = (int) ($announced[$member['member']] ?? 0);

                if ($member['level'] > $from) {
                    $picture->handle($this->user, CrewPicture::promotion($member, $from, MemberStory::lines($this->user, $member)), sprintf('%s reached level %d', $member['label'], $member['level']));
                }
            }
        }

        $this->user->forceFill(['crew_levels' => $levels])->save();
    }
}
