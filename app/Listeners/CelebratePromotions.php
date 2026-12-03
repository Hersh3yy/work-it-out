<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\LogRecorded;
use App\Jobs\AnnouncePromotions;

/**
 * Checks for a level-up after every saved log, a few seconds later so the
 * card arrives after the receipt. An undo changes nothing: a level never drops.
 */
final class CelebratePromotions
{
    private const int AFTER_THE_RECEIPT_SECONDS = 10;

    public function handleRecorded(LogRecorded $event): void
    {
        if (! config('fitness.promotions_enabled')) {
            return;
        }

        AnnouncePromotions::dispatch($event->log->user)->delay(now()->addSeconds(self::AFTER_THE_RECEIPT_SECONDS));
    }
}
