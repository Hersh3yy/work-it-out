<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Channels\ChatChannels;
use App\Conversation\Commands\BodyCommand;
use App\Exceptions\ChatUnavailable;
use App\Models\ChannelIdentity;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Every other day from the scheduler, asked or not (Hiren, 14 Dec): the
 * /body picture and its line to everyone who gets the morning message
 * (/daily off turns this off too). No AI. With --user it sends to that one
 * person now, whatever the day.
 */
#[Description('Send the body picture every other day to everyone who gets the morning message')]
#[Signature('coach:body {--user= : Send to this email now}')]
final class CoachBody extends Command
{
    public function handle(BodyCommand $body, ChatChannels $channels): int
    {
        if ($this->option('user') === null && ! self::isItsDay()) {
            return self::SUCCESS;
        }

        $users = $this->option('user') !== null
            ? User::query()->where('email', (string) $this->option('user'))->get()
            : User::query()->whereNotNull('daily_coaching_hour')->whereHas('channelIdentities')->get();

        $users->each(fn (User $user) => $this->send($user, $body->reply($user), $channels));
        $this->line(sprintf('Sent %d body picture(s).', $users->count()));

        return self::SUCCESS;
    }

    /** Counted in whole days since 1970, so every other day holds across the turn of a year. */
    private static function isItsDay(): bool
    {
        $every = (int) config('coach.body.every_days');

        return $every > 0 && intdiv(today()->getTimestamp() + today()->getOffset(), 86400) % $every === 0;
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
