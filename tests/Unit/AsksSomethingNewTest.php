<?php

declare(strict_types=1);

use App\Coach\Rules\AsksSomethingNew;
use App\Coach\Rules\CommentIsTwoLinesAndOneAsk;
use App\Coach\Rules\PlainWordsInChat;
use App\Coach\Rules\QuestionLine;
use App\Limitations\BodyWords;

it('knows a question without its question mark', function (string $line, bool $question): void {
    expect(QuestionLine::is($line))->toBe($question);
})->with([
    ['How was the lower back during yoga', true],
    ['Did the squats feel heavy?', true],
    ['Squat stayed at 80 kg.', false],
    ['Discipline shows in the work.', false],
]);

it('names body parts as one word each', function (): void {
    expect(BodyWords::in('lower back and both knees, sore shoulders'))->toBe(['back', 'knee', 'shoulder']);
});

it('cuts a question on the same body part as the last one, or on a healed one', function (): void {
    $answer = "Squats at 80 again.\nHow did the lower back feel during the run";

    expect(new AsksSomethingNew('How was the lower back during yoga', [])->apply($answer))->toBe('Squats at 80 again.')
        ->and(new AsksSomethingNew(null, ['back'])->apply($answer))->toBe('Squats at 80 again.')
        ->and(new AsksSomethingNew('How did the run feel', [])->apply($answer))->toBe($answer);
});

it('keeps a comment from asking about the back twice in other words', function (): void {
    $shape = new CommentIsTwoLinesAndOneAsk('Good stretch for the core. How did the lower back feel during the session?');

    expect($shape->apply("Feeling stronger is a good sign\nHow was the lower back during yoga"))->toBe('Feeling stronger is a good sign');
});

it('words readiness numbers in the chat', function (): void {
    expect(new PlainWordsInChat()->apply('Shoulders and upper back are still at 40 after yesterday. The lower back is at 100.'))
        ->toBe('Shoulders and upper back are still recovering after yesterday. The lower back is fresh.');
});
