<?php

use Statamic\Facades\Git;

test('a message reaches git exactly as written', function (string $message) {

    $this->touchContent();

    Git::commit($message);

    expect($this->lastMessage())->toBe($message);
    expect($this->repo . '/pwned')->not->toBeFile();

})->with([
    'double quotes' => ['Update "Contact" (pages)'],
    'apostrophe' => ["Arno's page"],
    'backticks' => ['Run `touch pwned` now'],
    'command substitution' => ['Total $(touch pwned) and $HOME and ${PATH}'],
    'backslashes' => ['C:\\path\\to \\" end\\'],
    'quote breakout' => ['x"; touch pwned; echo "'],
    'newlines' => ["Subject\n\n- one \"two\"\n- three"],
    'shell characters' => ['a | b & c ; d > e < f * ? ~ ! # % ^ ( ) [ ] { }'],
    'antlers' => ['{{ config:app:key }} and {{ git }}'],
]);

test('an entry title is not interpreted on its way into the commit', function () {

    $this->entry('"$(touch pwned)" `ls` {{ config:app:key }} \\');

    expect($this->lastMessage())->toBe('Add ""$(touch pwned)" `ls` {{ config:app:key }} \\" (pages)');
    expect($this->repo . '/pwned')->not->toBeFile();

});

test('the committer name and email keep Statamics own escaping', function () {

    config(['statamic.git.user.name' => 'A "quoted" $name', 'statamic.git.use_authenticated' => false]);
    $this->touchContent();

    Git::commit('Message');

    expect($this->git('log', '-1', '--format=%an'))->toBe('A quoted $name');

});

test('a command template that cannot be escaped for keeps the original message', function (string $template) {

    config(['statamic.git.commands' => [
        '{{ git }} add {{ paths }}',
        '{{ git }} -c "user.name=Test" -c "user.email=test@example.com" commit -m ' . $template,
    ]]);

    $this->entry('x; touch pwned');

    expect($this->lastMessage())->toContain('Entry saved')->not->toContain('pwned');
    expect($this->repo . '/pwned')->not->toBeFile();

})->with([
    'single quotes' => ["'{{ message }}'"],
    'a variable inside the quotes' => ['"$HOME {{ message }}"'],
    'a backslash inside the quotes' => ['"a\\b {{ message }}"'],
    'backticks inside the quotes' => ['"`echo hi` {{ message }}"'],
]);

test('text of the site next to the message inside the quotes is kept', function () {

    config(['statamic.git.commands' => [
        '{{ git }} add {{ paths }}',
        '{{ git }} -c "user.name=Test" -c "user.email=test@example.com" commit -m "[BOT] {{ message }} [skip ci]"',
    ]]);

    $this->entry('"$(touch pwned)" `ls` {{ config:app:key }} \\');

    expect($this->lastMessage())->toBe('[BOT] Add ""$(touch pwned)" `ls` {{ config:app:key }} \\" (pages) [skip ci]');
    expect($this->repo . '/pwned')->not->toBeFile();

});

test('extra commands without the message do not matter', function () {

    config(['statamic.git.commands' => array_merge(["echo 'hi'"], config('statamic.git.commands'))]);

    $this->entry('Contact');

    expect($this->lastMessage())->toBe('Add "Contact" (pages)');

});
