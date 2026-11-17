<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who started a coach turn: the person asked, the coach wrote first (the
 * morning message), or the coach commented on a log that asked nothing.
 */
enum CoachTurnKind: string
{
    case Asked = 'asked';
    case Daily = 'daily';
    case Comment = 'comment';
}
