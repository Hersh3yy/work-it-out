<?php

declare(strict_types=1);

namespace App\Channels;

use App\Exceptions\ChatUnavailable;
use App\Models\ChannelIdentity;
use App\Models\User;

/**
 * A picture on every linked chat that can show one. A chat that cannot take
 * it this time is reported and skipped: the command's line of text still goes.
 */
final readonly class SendPicture
{
    public function __construct(private ChatChannels $channels) {}

    public function handle(User $user, string $png, string $caption): void
    {
        $user->channelIdentities->each(fn (ChannelIdentity $identity) => $this->sendTo($identity, $png, $caption));
    }

    private function sendTo(ChannelIdentity $identity, string $png, string $caption): void
    {
        try {
            $this->channels->for($identity->provider)?->sendPicture($identity->external_id, $png, $caption);
        } catch (ChatUnavailable $e) {
            report($e);
        }
    }
}
