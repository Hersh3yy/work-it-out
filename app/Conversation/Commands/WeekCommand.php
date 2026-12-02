<?php

declare(strict_types=1);

namespace App\Conversation\Commands;

use App\Channels\ChatChannels;
use App\Exceptions\ChatUnavailable;
use App\Models\ChannelIdentity;
use App\Models\User;
use App\Profile\WeekVolume;
use App\Visuals\WeekPicture;

/**
 * /week: the week as a picture on every linked chat that can show one, and
 * one line of text after it (the line alone where no picture can go).
 */
final readonly class WeekCommand implements ChatCommand
{
    public function __construct(private ChatChannels $channels) {}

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
        $line = sprintf('This week: %d %s, %s kg.', count($volume['sessions']), count($volume['sessions']) === 1 ? 'session' : 'sessions', number_format($volume['total_kg'], 0, '.', ','));
        $png = WeekPicture::for($user);

        $user->channelIdentities->each(fn (ChannelIdentity $identity) => $this->sendTo($identity, $png));

        return $line;
    }

    /** A chat that cannot take the picture still gets the line. */
    private function sendTo(ChannelIdentity $identity, string $png): void
    {
        try {
            $this->channels->for($identity->provider)?->sendPicture($identity->external_id, $png, 'Your week');
        } catch (ChatUnavailable $e) {
            report($e);
        }
    }
}
