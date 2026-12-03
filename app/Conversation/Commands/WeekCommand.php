<?php

declare(strict_types=1);

namespace App\Conversation\Commands;

use App\Channels\SendPicture;
use App\Models\User;
use App\Profile\WeekVolume;
use App\Visuals\WeekPicture;

/**
 * /week: the week as a picture on every linked chat that can show one, and
 * one line of text after it (the line alone where no picture can go).
 */
final readonly class WeekCommand implements ChatCommand
{
    public function __construct(private SendPicture $picture) {}

    public function names(): array
    {
        return ['week'];
    }

    public function menuDescription(): string
    {
        return 'Your week as a picture';
    }

    public function reply(User $user, string $argument = ''): string
    {
        $volume = WeekVolume::for($user);
        $sessions = count($volume['sessions']);
        $this->picture->handle($user, WeekPicture::for($user), 'Your week');

        return sprintf('This week: %d %s, %s kg.', $sessions, $sessions === 1 ? 'session' : 'sessions', number_format($volume['total_kg'], 0, '.', ','));
    }
}
