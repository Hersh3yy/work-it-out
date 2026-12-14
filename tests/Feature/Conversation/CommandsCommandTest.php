<?php

declare(strict_types=1);

use App\Channels\HandleInboundMessage;
use App\Conversation\Commands\ChatCommands;
use App\Conversation\Commands\CommandsCommand;
use App\Models\User;

it('lists every command once, grouped, with its other names and its line', function (): void {
    $glossary = app(CommandsCommand::class)->reply(User::factory()->create());

    expect($glossary)->toStartWith("Your commands\n\nLog and fix\n/undo: Remove your last log\n/better (or /healed): An injury has healed\n\nSee your training\n/week: ")
        ->toContain("Plan\n/focus: ", "\n/daily (or /morning): Your morning message", "You and the app\n/me (or /profile): ", '/commands (or /glossary): Every command, explained')
        ->toEndWith(CommandsCommand::CLOSING)
        ->not->toContain('More');

    foreach (app(ChatCommands::class)->all() as $command) {
        expect(substr_count($glossary, "\n/".$command->names()[0].':') + substr_count($glossary, "\n/".$command->names()[0].' (or'))->toBe(1);
    }
});

it('answers /glossary in the chat', function (): void {
    linkedUser();

    expect(app(HandleInboundMessage::class)->handle(telegramText('/glossary')))->toStartWith('Your commands');
});
