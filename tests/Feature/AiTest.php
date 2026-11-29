<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Statamic\Facades\Git;
use Statamic\Facades\User;

function answer($text)
{

    return Http::response([
        'id' => 'msg_1',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-haiku-5-5',
        'content' => [['type' => 'text', 'text' => $text]],
        'stop_reason' => 'end_turn',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
    ]);

}

beforeEach(function () {

    Http::preventStrayRequests();

    config([
        'ai.providers.anthropic.key' => 'test-key',
        'statamic.git.queue_connection' => 'database',
        'statamic.stache.stores.form-submissions.directory' => $this->repo . '/forms',
        'statamic.stache.stores.users.directory' => $this->repo . '/content/members',
    ]);

    $this->settings(['mode' => 'ai']);
    $this->manually();

});

test('the providers answer becomes the message', function () {

    Http::fake(['*' => answer("```\nWelcome visitors on the contact page\n```\n\nCo-Authored-By: Evil <e@x.y>")]);

    $this->entry('Contact');
    Git::commit();

    expect($this->lastMessage())->toBe('Welcome visitors on the contact page');

    Http::assertSent(fn (Request $request) => $request['model'] === 'claude-haiku-5-5'
        && $request->hasHeader('x-api-key', 'test-key'));

});

test('a long subject is shortened and trailers are kept', function () {

    Http::fake(['*' => answer(str_repeat('word ', 40) . "\n- detail")]);

    $this->entry('Contact');
    Git::commit("Content saved\n\nCo-Authored-By: Kim <kim@example.com>");

    $lines = explode("\n", $this->lastMessage());

    expect(mb_strlen($lines[0]))->toBeLessThanOrEqual(72);
    expect($this->lastMessage())->toEndWith("- detail\n\nCo-Authored-By: Kim <kim@example.com>");

});

test('the model and style instructions come from the settings', function () {

    $this->settings(['mode' => 'ai', 'model' => 'claude-opus-5-5', 'instructions' => 'Use Conventional Commits']);
    config(['statamic.git.locale' => 'de']);
    Http::fake(['*' => answer('docs: contact')]);

    $this->entry('Contact');
    Git::commit();

    Http::assertSent(fn (Request $request) => $request['model'] === 'claude-opus-5-5'
        && str_contains(json_encode($request->data()), 'Use Conventional Commits')
        && str_contains($request['system'][0]['text'] ?? $request['system'], 'locale "de"'));

});

test('a failure falls back to the rule based message', function (Closure $response) {

    Http::fake(['*' => $response()]);

    $this->entry('Contact');
    Git::commit();

    expect($this->lastMessage())->toBe('Add "Contact" (pages)');

})->with([
    'server error' => [fn () => Http::response(['error' => ['message' => 'boom']], 500)],
    'invalid key' => [fn () => Http::response(['error' => ['message' => 'no']], 401)],
    'timeout' => [fn () => Http::failedConnection()],
    'empty answer' => [fn () => answer('   ')],
]);

test('the utility page says how the last attempt went', function (Closure $response, string $expected) {

    Http::fake(['*' => $response()]);

    $this->entry('Contact');
    Git::commit();

    $this->withoutVite()
        ->actingAs(User::make()->id('1')->email('a@example.com')->makeSuper())
        ->get(cp_route('utilities.captains-log'))
        ->assertSee($expected)
        ->assertDontSee('<b>', false);

})->with([
    'answered' => [fn () => answer('Welcome visitors on the contact page'), 'Last summary:'],
    'failed' => [fn () => Http::response(['error' => ['message' => 'boom <b>']], 500), 'The last attempt failed'],
]);

test('the provider is not called', function (array $config, array $settings) {

    config($config);
    $this->settings(array_merge(['mode' => 'ai'], $settings));

    $this->entry('Contact');
    Git::commit();

    expect($this->lastMessage())->toBe('Add "Contact" (pages)');
    Http::assertNothingSent();

})->with([
    'rules mode' => [[], ['mode' => 'rules']],
    'no key' => [['ai.providers.anthropic.key' => null], []],
]);

test('on the command line the provider is asked whatever the queue', function () {

    config(['statamic.git.queue_connection' => 'sync']);
    Http::fake(['*' => answer('Welcome visitors')]);

    $this->entry('Contact');
    Git::commit();

    expect($this->lastMessage())->toBe('Welcome visitors');

});

test('form submissions, users and addon settings never leave the server', function () {

    Http::fake(['*' => answer('Update content')]);

    $this->actingAs(User::make()->id('1')->email('arno@example.com')->data(['name' => 'Secret Author'])->makeSuper());

    $this->entry('Contact');
    $this->touchContent('content/pages/visible.md', "title: visible-marker\n");
    $this->touchContent('forms/contact/123.yaml', "email: submission-secret@example.com\n");
    $this->touchContent('content/members/hidden@example.com.yaml', "name: user-secret\n");

    Git::commit();

    Http::assertSent(function (Request $request) {

        $body = json_encode($request->data(), JSON_UNESCAPED_SLASHES);

        expect($body)
            ->toContain('visible-marker')
            ->not->toContain('submission-secret')
            ->not->toContain('forms/contact')
            ->not->toContain('user-secret')
            ->not->toContain('hidden@example.com')
            ->not->toContain('Secret Author');

        return true;

    });

});

test('the provider is not called when only excluded files changed', function () {

    User::make()->id('1')->email('kim@example.com')->save();
    $this->touchContent('forms/contact/123.yaml', "email: submission@example.com\n");
    $this->touchContent('content/members/kim@example.com.yaml', "name: Kim\n");

    Git::commit();

    expect($this->lastMessage())->toBe('Add 1 user');
    Http::assertNothingSent();

});

test('a file that is not text is named but not sent', function () {

    Http::fake(['*' => answer('Update content')]);

    $this->touchContent('content/config.php', "old-php\n");
    $this->git('add', '.');
    $this->git('-c', 'user.name=T', '-c', 'user.email=t@example.com', 'commit', '-q', '-m', 'Base');

    $this->touchContent('content/config.php', "new-php\n");
    $this->touchContent('content/new.php', "untracked-php\n");
    $this->entry('Contact');

    Git::commit();

    Http::assertSent(function (Request $request) {

        $body = json_encode($request->data(), JSON_UNESCAPED_SLASHES);

        expect($body)->toContain('content/config.php')->not->toContain('new-php')->not->toContain('untracked-php');

        return true;

    });

});

test('a changed or deleted file is sent as a capped diff', function () {

    Http::fake(['*' => answer('Update content')]);

    $this->touchContent('content/edit.md', "old-line\n");
    $this->touchContent('content/gone.md', "removed-line\n");
    $this->git('add', '.');
    $this->git('-c', 'user.name=T', '-c', 'user.email=t@example.com', 'commit', '-q', '-m', 'Base');

    $this->touchContent('content/edit.md', "new-line\n" . str_repeat("filler filler\n", 3000));
    unlink($this->repo . '/content/gone.md');
    $this->entry('Contact');

    Git::commit();

    Http::assertSent(function (Request $request) {

        $body = json_encode($request->data());

        expect($body)->toContain('-old-line')->toContain('+new-line')->toContain('-removed-line');
        expect(strlen($body))->toBeLessThan(20000);

        return true;

    });

});
