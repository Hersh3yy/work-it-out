<?php

declare(strict_types=1);

return [

    /*
    | What the coach sees (App\Coach\CoachContext). Kept small on purpose: the
    | whole context goes into every coach call, so it has to stay cheap and
    | the same size however long someone has been logging.
    */
    /*
    | The talking coach (App\Conversation\TalkingReply, 14 Dec): one reply per
    | message that decides how much to suggest, over the chat of the last
    | hours. Off, the earlier pipeline answers (RespondToText).
    */
    'talking' => [
        'enabled' => (bool) env('COACH_TALKING', true),
        'messages' => 20,
        'hours' => 72,
        'max_tokens' => 1500,
    ],

    'context' => [
        // Raised 9 Dec on Hiren's ok to spend about 25 percent more: 12 to 15 logs, 6 to 8 exchanges.
        'recent_logs' => (int) env('COACH_RECENT_LOGS', 15),
        'message_chars' => 300,
        'limitation_updates' => 5,
        'turns' => 8,
        'turn_hours' => 72,
        'turn_chars' => 600,
        // An intention with a day ("tomorrow bench 85") reaches the coach on that day when said within this many days.
        'planned_days' => 14,
        // The lift book: every lift logged in this many days, at most this many, newest first (App\Coach\LiftBook).
        'lift_book_days' => 56,
        'lift_book_lifts' => 20,
    ],

    // Output budget per answer depth (App\Coach\AnswerDepth).
    // The Sunday chronicle, sent by itself to everyone who gets the morning message, with the ask for next week's focus.
    // The /body picture every other day, asked or not (Hiren, 14 Dec); 0 turns it off.
    'body' => [
        'every_days' => (int) env('COACH_BODY_EVERY_DAYS', 2),
        'at' => env('COACH_BODY_AT', '18:00'),
    ],

    'chronicle' => [
        'sunday_enabled' => (bool) env('CHRONICLE_SUNDAY_ENABLED', true),
        'at' => env('CHRONICLE_SUNDAY_AT', '19:00'),
    ],

    'max_tokens' => [
        'quick' => (int) env('COACH_TOKENS_QUICK', 800),
        'plan' => (int) env('COACH_TOKENS_PLAN', 1500),
        'explain' => (int) env('COACH_TOKENS_EXPLAIN', 2000),
        'routine' => (int) env('COACH_TOKENS_ROUTINE', 800),
        'numbers' => (int) env('COACH_TOKENS_NUMBERS', 400),
    ],

    // After a coach answer, a message the interpreter cannot place counts as a
    // follow-up for this long ("you got that wrong", "and on the bike?").
    'follow_up_minutes' => (int) env('COACH_FOLLOW_UP_MINUTES', 30),

    // Coach questions per person per day. Logging is never capped.
    'daily_limit' => (int) env('COACH_DAILY_LIMIT', 30),

    /*
    | The morning message: once a day, at the person's hour (users.daily_coaching_hour,
    | /daily in chat, null is off) in the app's timezone, the coach writes first. Nobody
    | who has been silent for quiet_after_days gets one.
    */
    'daily' => [
        'enabled' => (bool) env('COACH_DAILY_ENABLED', true),
        'default_hour' => 8,
        'quiet_after_days' => 14,
    ],

];
