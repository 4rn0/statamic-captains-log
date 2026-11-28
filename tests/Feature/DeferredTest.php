<?php

use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Http;
use Statamic\Facades\Git;

beforeEach(function () {

    Http::preventStrayRequests();
    Http::fake(['*' => Http::response([
        'id' => 'msg_1',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-haiku-5-5',
        'content' => [['type' => 'text', 'text' => 'Welcome visitors']],
        'stop_reason' => 'end_turn',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
    ])]);

    config([
        'ai.providers.anthropic.key' => 'test-key',
        'queue.connections.deferred' => ['driver' => 'deferred'],
        'statamic.git.queue_connection' => 'deferred',
    ]);

    $this->settings(['mode' => 'ai']);

    // As in a web request
    (fn () => $this->isRunningInConsole = false)->call(app());

});

afterEach(function () {

    (fn () => $this->isRunningInConsole = true)->call(app());

});

test('a deferred commit asks the provider after the request, once for all its saves', function () {

    $this->entry('Contact');
    $this->entry('About');

    Http::assertNothingSent();
    expect($this->git('log', '--format=%s'))->toBe('Initial');

    app(DeferredCallbackCollection::class)->invoke();

    expect($this->git('log', '--format=%s'))->toBe("Welcome visitors\nInitial");
    Http::assertSentCount(1);

});

test('a save with a sync queue does not wait for the provider', function (array $config) {

    config($config);

    $this->entry('Contact');

    expect($this->lastMessage())->toBe('Add "Contact" (pages)');
    Http::assertNothingSent();

})->with([
    'sync queue' => [['statamic.git.queue_connection' => 'sync']],
    'default queue is sync' => [['statamic.git.queue_connection' => null, 'queue.default' => 'sync']],
]);

test('the commit button does not make the request wait for the provider', function () {

    $this->manually();
    $this->entry('Contact');

    Git::commit();

    expect($this->lastMessage())->toBe('Add "Contact" (pages)');
    Http::assertNothingSent();

});

test('the commit button stays rule based after a commit job ran', function () {

    $this->entry('Contact');
    app(DeferredCallbackCollection::class)->invoke();

    $this->manually();
    $this->entry('About');

    Git::commit();

    expect($this->lastMessage())->toBe('Add "About" (pages)');
    Http::assertSentCount(1);

});
