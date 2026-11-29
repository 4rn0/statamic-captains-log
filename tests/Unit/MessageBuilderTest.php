<?php

use Arnohoogma\StatamicCaptainsLog\MessageBuilder;
use Illuminate\Support\Facades\Lang;

function change($action, $title, $type = 'entry', $container = 'pages', $user = 'Arno', $site = null)
{

    return compact('action', 'title', 'type', 'container', 'user', 'site');

}

test('one change is a single line with the author', function () {

    expect((new MessageBuilder([change('saved', 'Contact')]))->build())
        ->toBe('Update "Contact" (pages) - by Arno');

});

test('a batch gets a subject and a bullet per change, updates first', function () {

    $message = (new MessageBuilder([
        change('created', 'Party', container: 'events'),
        change('saved', 'Contact'),
        change('created', 'Fair', container: 'events'),
    ]))->build();

    expect($message)->toBe(implode("\n", [
        'Update "Contact" (pages), add 2 events - by Arno',
        '',
        '- Update "Contact" (pages)',
        '- Add "Party" (events)',
        '- Add "Fair" (events)',
    ]));

});

test('the same verb is not repeated', function () {

    $message = (new MessageBuilder([change('saved', 'Contact'), change('saved', 'Header', 'global', null)]))->build();

    expect(explode("\n", $message)[0])->toBe('Update "Contact" (pages), global set "Header" - by Arno');

});

test('several authors, or trailers, leave out who did it', function () {

    expect((new MessageBuilder([change('saved', 'A'), change('saved', 'B', user: 'Kim')]))->build())
        ->not->toContain(' - by ');

    expect((new MessageBuilder([change('saved', 'A')]))->build(withAuthor: false))->toBe('Update "A" (pages)');

});

test('the author is not repeated when Git already commits as that user', function () {

    expect((new MessageBuilder([change('saved', 'A')]))->build(committer: 'Arno'))->toBe('Update "A" (pages)');
    expect((new MessageBuilder([change('saved', 'A')]))->build(committer: 'Spock'))->toBe('Update "A" (pages) - by Arno');

});

test('a long batch is cut off after 50 bullets', function () {

    $lines = explode("\n", (new MessageBuilder(array_map(fn ($i) => change('saved', "Item $i"), range(1, 2000))))->build());

    expect($lines)->toHaveCount(53);
    expect($lines[0])->toBe('Update 2000 pages - by Arno');
    expect($lines[51])->toBe('- Update "Item 50" (pages)');
    expect($lines[52])->toBe('- ... and 1950 more');

});

test('the subject never exceeds 72 characters', function (array $changes) {

    $subject = explode("\n", (new MessageBuilder($changes))->build())[0];

    expect(mb_strlen($subject))->toBeLessThanOrEqual(72)->toBeGreaterThan(5);

})->with([
    'one long title' => [[change('saved', str_repeat('Very long title ', 10))]],
    'many collections' => [array_map(fn ($i) => change('saved', "Item $i", container: "collection_number_$i"), range(1, 30))],
    'long author' => [[change('saved', 'Contact', user: str_repeat('Name ', 30))]],
    'long title and multibyte' => [[change('deleted', str_repeat('éüà ', 40))]],
]);

test('a long title is shortened and keeps its collection', function () {

    expect((new MessageBuilder([change('saved', str_repeat('Long ', 30))]))->build())
        ->toStartWith('Update "Long Long')
        ->toEndWith('..." (pages)');

});

test('an update names its fields, a batch only in the list', function () {

    $contact = change('saved', 'Contact') + ['fields' => ['title', 'intro']];

    expect((new MessageBuilder([$contact]))->build())->toBe('Update "Contact" (pages): title, intro - by Arno');

    expect((new MessageBuilder([$contact, change('created', 'About') + ['fields' => ['title']]]))->build())->toBe(implode("\n", [
        'Update "Contact" (pages), add "About" (pages) - by Arno',
        '',
        '- Update "Contact" (pages): title, intro',
        '- Add "About" (pages)',
    ]));

});

test('fields that do not fit are left out of the subject', function () {

    $fields = array_map(fn ($number) => 'field_' . $number, range(1, 12));

    expect((new MessageBuilder([change('saved', 'Contact') + ['fields' => $fields]]))->build())
        ->toBe('Update "Contact" (pages) - by Arno');

});

test('publishing, unpublishing, renaming and moving have their own verb', function () {

    $message = (new MessageBuilder([
        change('deleted', 'Old'),
        change('moved', 'beach.jpg', 'asset', 'photos') + ['to' => '2027'],
        change('renamed', 'beach.jpg', 'asset', 'photos') + ['to' => 'sea.jpg'],
        change('unpublished', 'Draft'),
        change('published', 'News'),
        change('saved', 'Contact'),
    ]))->build(withAuthor: false);

    expect(array_slice(explode("\n", $message), 2))->toBe([
        '- Update "Contact" (pages)',
        '- Publish "News" (pages)',
        '- Unpublish "Draft" (pages)',
        '- Rename "beach.jpg" to "sea.jpg" (photos)',
        '- Move "beach.jpg" to "2027" (photos)',
        '- Delete "Old" (pages)',
    ]);

    expect((new MessageBuilder([change('renamed', 'beach.jpg', 'asset', 'photos') + ['to' => 'sea.jpg']], 'nl'))->build(withAuthor: false))
        ->toBe('"beach.jpg" naar "sea.jpg" (photos) hernoemd');

});

test('a tree change caused by adding an entry is left out', function () {

    expect((new MessageBuilder([change('created', 'About'), change('saved', 'Pages', 'tree')]))->build())
        ->toBe('Add "About" (pages) - by Arno');

    expect((new MessageBuilder([change('saved', 'Pages', 'tree')]))->build())
        ->toBe('Update page tree "Pages" - by Arno');

});

test('users and submissions are only counted', function () {

    expect((new MessageBuilder([change('saved', null, 'user', null)]))->build())->toBe('Update 1 user - by Arno');

});

test('an updated user is left out next to other changes', function () {

    $user = change('saved', null, 'user', null, user: 'Kim');

    expect((new MessageBuilder([change('saved', 'Contact'), $user]))->build())->toBe('Update "Contact" (pages) - by Arno');
    expect((new MessageBuilder([change('saved', 'Contact'), change('created', null, 'user', null)]))->build())
        ->toContain('- Add 1 user');

});

test('a revision is left out next to other changes', function () {

    $revision = change('saved', 'Contact', 'revision', null);

    expect((new MessageBuilder([change('saved', 'Contact'), $revision]))->build())->toBe('Update "Contact" (pages) - by Arno');
    expect((new MessageBuilder([$revision]))->build())->toBe('Update revision of "Contact" - by Arno');
    expect((new MessageBuilder([$revision, change('saved', null, 'user', null)]))->build())->toContain('- Update 1 user');

});

test('line breaks in a title cannot add lines to the message', function () {

    expect((new MessageBuilder([change('saved', "Two\n\nCo-Authored-By: x <x@y>")]))->build())
        ->not->toContain("\n");

});

test('bullets name the site when there is more than one', function () {

    $message = (new MessageBuilder([change('saved', 'A', site: 'en'), change('saved', 'B', site: 'nl')]))->build();

    expect($message)->toContain('- Update "A" (pages) [en]')->toContain('- Update "B" (pages) [nl]');

});

test('every language has every key', function () {

    $english = require __DIR__ . '/../../resources/lang/en/commit.php';
    $cp = require __DIR__ . '/../../resources/lang/en/cp.php';

    expect(array_keys(require __DIR__ . '/../../resources/lang/nl/commit.php'))->toBe(array_keys($english));
    expect(array_keys(require __DIR__ . '/../../resources/lang/nl/cp.php'))->toBe(array_keys($cp));

});

test('the message follows the locale', function (string $locale) {

    expect((new MessageBuilder([change('saved', 'Contact')], $locale))->build())
        ->toBe('"Contact" (pages) bijgewerkt - door Arno');

})->with(['nl', 'nl_NL', 'nl-BE']);

test('a locale without translations gets English', function () {

    expect((new MessageBuilder([change('saved', 'Contact')], 'de'))->build())->toBe('Update "Contact" (pages) - by Arno');

});

test('a published translation is used', function () {

    Lang::addLines(['commit.saved' => ':items aktualisiert'], 'de', 'captainslog');

    expect((new MessageBuilder([change('saved', 'Contact')], 'de'))->build(withAuthor: false))->toBe('"Contact" (pages) aktualisiert');

});
