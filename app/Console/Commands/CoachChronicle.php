<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Channels\ChatChannels;
use App\Conversation\Commands\ChronicleCommand;
use App\Exceptions\ChatUnavailable;
use App\Models\ChannelIdentity;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sunday evening from the scheduler: the week's chronicle as a picture and
 * its line, with the ask for next week's focus, to everyone who gets the
 * morning message (turning that off with /daily off turns this off too).
 * No AI. With --user it sends to that one person now.
 */
#[Description('Send the week\'s chronicle to everyone who gets the morning message')]
#[Signature('coach:chronicle {--user= : Send to this email now}')]
final class CoachChronicle extends Command
{
    public function handle(ChronicleCommand $chronicle, ChatChannels $channels): int
    {
        $users = $this->option('user') !== null
            ? User::query()->where('email', (string) $this->option('user'))->get()
            : User::query()->whereNotNull('daily_coaching_hour')->whereHas('channelIdentities')->get();

        if ($this->option('user') === null && ! config('coach.chronicle.sunday_enabled')) {
            return self::SUCCESS;
        }

        $users->each(fn (User $user) => $this->send($user, $chronicle->reply($user), $channels));
        $this->line(sprintf('Sent %d chronicle(s).', $users->count()));

        return self::SUCCESS;
    }

    private function send(User $user, string $line, ChatChannels $channels): void
    {
        $user->channelIdentities->each(static function (ChannelIdentity $identity) use ($line, $channels): void {
            try {
                $channels->for($identity->provider)?->send($identity->external_id, $line);
            } catch (ChatUnavailable $e) {
                report($e);
            }
        });
    }
}
