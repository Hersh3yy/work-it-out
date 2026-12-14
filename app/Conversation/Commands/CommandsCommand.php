<?php

declare(strict_types=1);

namespace App\Conversation\Commands;

use App\Models\User;

/**
 * /commands: every slash command, grouped and each with its one line,
 * read from the configured list so a new command shows up by itself
 * (Hiren, 14 Dec: "a nice glossary of available commands").
 */
final readonly class CommandsCommand implements ChatCommand
{
    public const string CLOSING = 'Anything else: just text me what you did, or ask me something.';

    /** @var array<string, list<string>> group => the first name of each command in it, in the order shown */
    private const array GROUPS = [
        'Log and fix' => ['undo', 'better'],
        'See your training' => ['week', 'body', 'lift', 'crew', 'goals', 'chronicle'],
        'Plan' => ['focus', 'daily'],
        'You and the app' => ['me', 'login', 'help', 'commands'],
    ];

    private const string MORE = 'More';

    public function __construct(private ChatCommands $commands) {}

    public function names(): array
    {
        return ['commands', 'glossary'];
    }

    public function menuDescription(): string
    {
        return 'Every command, explained';
    }

    public function reply(User $user, string $argument = ''): string
    {
        $sections = array_map(
            static fn (string $group, array $lines): string => $group."\n".implode("\n", $lines),
            array_keys($grouped = $this->grouped()),
            $grouped,
        );

        return "Your commands\n\n".implode("\n\n", $sections)."\n\n".self::CLOSING;
    }

    /** @return array<string, list<string>> group => its lines, in the order GROUPS gives, the rest under More, empty groups left out */
    private function grouped(): array
    {
        $byName = collect($this->commands->all())->keyBy(static fn (ChatCommand $command): string => $command->names()[0]);
        $linesFor = static fn (array $names): array => collect($names)
            ->filter(static fn (string $name): bool => $byName->has($name))
            ->map(static fn (string $name): string => self::line($byName[$name]))
            ->values()->all();

        $grouped = array_map($linesFor, self::GROUPS);
        $grouped[self::MORE] = $linesFor($byName->keys()->diff(array_merge(...array_values(self::GROUPS)))->all());

        return array_filter($grouped);
    }

    /** "/better (or /healed): An injury has healed" */
    private static function line(ChatCommand $command): string
    {
        [$name, $aliases] = [$command->names()[0], array_slice($command->names(), 1)];
        $also = $aliases === [] ? '' : ' (or /'.implode(', /', $aliases).')';

        return '/'.$name.$also.': '.$command->menuDescription();
    }
}
