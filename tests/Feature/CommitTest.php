<?php

use Arnohoogma\StatamicCaptainsLog\ChangeLog;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Git;
use Statamic\Facades\User;

function author($name)
{

    return User::make()->id($name)->email(strtolower($name) . '@example.com')->data(['name' => $name])->makeSuper();

}

test('a save commits with a message about what changed', function () {

    $this->actingAs(author('Arno'));

    $this->entry('Contact');

    expect($this->lastMessage())->toBe('Add "Contact" (pages)');
    expect($this->git('log', '-1', '--format=%an'))->toBe('Arno');
    expect(app(ChangeLog::class)->all())->toBe([]);

});

test('the author is named when Git commits as someone else', function () {

    config(['statamic.git.use_authenticated' => false]);

    $this->actingAs(author('Arno'));

    $this->entry('Contact');

    expect($this->lastMessage())->toBe('Add "Contact" (pages) - by Arno');

});

test('an update and a delete are named as such', function () {

    $entry = $this->entry('Contact');

    $this->touchContent();
    $entry->set('title', 'Contact us')->save();

    expect($this->lastMessage())->toBe('Update "Contact us" (pages): title');

    $this->touchContent();
    $entry->delete();

    expect($this->lastMessage())->toBe('Delete "Contact us" (pages)');

});

test('publishing and unpublishing are named as such', function () {

    $entry = $this->entry('Contact');

    $this->touchContent();
    $entry->set('intro', 'Hello')->published(false)->save();

    expect($this->lastMessage())->toBe('Unpublish "Contact" (pages)');

    $this->touchContent();
    $entry->published(true)->save();

    expect($this->lastMessage())->toBe('Publish "Contact" (pages)');

});

test('a batch is compared with how the entry was before it', function () {

    $entry = $this->entry('Contact');

    $this->manually();
    $entry->published(false)->save();
    $entry->set('intro', 'Hello')->save();
    $entry->set('title', 'Contact us')->published(true)->save();

    $this->touchContent();
    Git::commit();

    expect($this->lastMessage())->toBe('Update "Contact us" (pages): intro, title');

});

test('a new entry that is saved again stays new, without fields', function () {

    $this->manually();
    $entry = $this->entry('Contact');
    $entry->set('intro', 'Hello')->published(false)->save();

    Git::commit();

    expect($this->lastMessage())->toBe('Add "Contact" (pages)');

});

test('a new entry in an ordered collection is named in the commit that takes it', function () {

    Collection::make('pages')->structureContents(['max_depth' => 1])->save();

    $this->entry('About');

    expect($this->git('log', '--reverse', '--format=%s'))->toContain('"About" (pages)');

});

test('an entry whose creation was cancelled is left out of the next commit', function () {

    $this->manually();
    $this->entry('Contact');

    Event::listen(EntrySaving::class, fn () => false);
    Entry::make()->collection('pages')->slug('ghost')->data(['title' => 'Ghost'])->save();

    expect(Cache::get(ChangeLog::KEY))->toHaveCount(2);

    Git::commit();

    expect($this->lastMessage())->toBe('Add "Contact" (pages)');
    expect(Cache::get(ChangeLog::KEY))->toBe([]);

});

test('a delayed commit describes the whole batch', function () {

    $this->loadLaravelMigrations();
    config(['statamic.git.queue_connection' => 'database', 'statamic.git.dispatch_delay' => 1]);

    $this->entry('Contact');
    $this->entry('Party', 'events');
    $this->entry('Fair', 'events');

    $this->travel(2)->minutes();
    Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);

    expect($this->lastMessage())
        ->toStartWith('Add "Contact" (pages), 2 events')
        ->toContain('- Add "Party" (events)')
        ->not->toContain('Content saved');

});

test('co-author trailers are kept', function () {

    $this->loadLaravelMigrations();
    config(['statamic.git.queue_connection' => 'database', 'statamic.git.dispatch_delay' => 1]);

    $this->actingAs(author('Arno'));
    $this->entry('One');

    $this->actingAs(author('Kim'));
    $this->entry('Two');

    $this->travel(2)->minutes();
    Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);

    expect($this->lastMessage())
        ->toStartWith('Add 2 pages')
        ->not->toContain(' - by ')
        ->toEndWith("\n\nCo-Authored-By: Arno <arno@example.com>\nCo-Authored-By: Kim <kim@example.com>");

});

test('trailers on a manual commit stay at the end', function () {

    $this->manually();
    $this->entry('One');

    Git::commit("Content saved\n\nCo-Authored-By: Kim <kim@example.com>");

    expect($this->lastMessage())->toBe("Add \"One\" (pages)\n\nCo-Authored-By: Kim <kim@example.com>");

});

test('without recorded changes the original message is used', function () {

    $this->touchContent();

    Git::commit('Deployed by hand');

    expect($this->lastMessage())->toBe('Deployed by hand');

});

test('records are forgotten even when there was nothing to commit', function () {

    $this->manually();
    $this->entry('One');
    \Illuminate\Support\Facades\File::cleanDirectory($this->repo . '/content');

    Git::commit();

    expect(app(ChangeLog::class)->all())->toBe([]);

});

test('the language is that of the default site, unless Statamic has a Git locale', function (?string $gitLocale, string $expected) {

    \Statamic\Facades\Site::setSites(['default' => ['name' => 'Site', 'url' => '/', 'locale' => 'nl_NL']]);
    config(['statamic.git.locale' => $gitLocale]);

    $this->entry('Contact');

    expect($this->lastMessage())->toBe($expected);

})->with([
    'default site' => [null, '"Contact" (pages) toegevoegd'],
    'git locale' => ['en', 'Add "Contact" (pages)'],
]);

test('turned off it changes nothing', function () {

    $this->settings(['enabled' => false]);

    $this->entry('Contact');

    expect($this->lastMessage())->toBe('Entry saved');
    expect(app(ChangeLog::class)->all())->toBe([]);

});

test('nothing is recorded when Git is off or the site is not Pro', function (string $key) {

    config([$key => false]);

    $this->entry('Contact');

    expect(app(ChangeLog::class)->all())->toBe([]);

})->with(['statamic.git.enabled', 'statamic.editions.pro']);

test('a broken message builder still commits with the original message', function () {

    \Illuminate\Support\Facades\Cache::forever(ChangeLog::KEY, ['broken' => ['token' => 'x']]);
    $this->touchContent();

    Git::commit();

    expect($this->lastMessage())->toBe('Content saved');

});

test('users are recorded without a name', function () {

    $this->manually();

    author('Kim')->save();

    expect(collect(app(ChangeLog::class)->all())->firstWhere('type', 'user')['title'])->toBeNull();

});
