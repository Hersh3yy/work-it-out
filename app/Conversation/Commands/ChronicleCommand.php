<?php

declare(strict_types=1);

namespace App\Conversation\Commands;

use App\Channels\SendPicture;
use App\Fitness\WeekFocusChoice;
use App\Models\User;
use App\Profile\WeekChronicle;
use App\Visuals\ChroniclePicture;

/** /chronicle: the week's chronicle as a picture, and one line of what it earned. */
final readonly class ChronicleCommand implements ChatCommand
{
    public function __construct(private SendPicture $picture) {}

    public function names(): array
    {
        return ['chronicle'];
    }

    public function menuDescription(): string
    {
        return 'The week\'s chronicle as a picture';
    }

    public function reply(User $user, string $argument = ''): string
    {
        $week = WeekChronicle::for($user);
        $this->picture->handle($user, ChroniclePicture::of($week), 'The week\'s chronicle');

        return sprintf('This week: %d %s trained, %d new %s, %d %s gained.%s',
            $week->sessions(), $week->sessions() === 1 ? 'day' : 'days',
            count($week->records), count($week->records) === 1 ? 'best' : 'bests',
            count($week->levels), count($week->levels) === 1 ? 'level' : 'levels',
            self::askForTheWeek($user));
    }

    /** On the day the chronicle is for, ask what the coming week leans on, unless it was picked already. */
    private static function askForTheWeek(User $user): string
    {
        return WeekFocusChoice::forWeek($user, WeekFocusChoice::weekPickedNow()) === null ? ' '.FocusCommand::ASK : '';
    }
}
