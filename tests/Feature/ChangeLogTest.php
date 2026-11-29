<?php

use Arnohoogma\StatamicCaptainsLog\ChangeLog;
use Arnohoogma\StatamicCaptainsLog\MessageBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Statamic\Events;
use Statamic\Facades;

beforeEach(function () {

    $this->manually();

});

test('renaming, moving and editing an asset are told apart', function () {

    Storage::fake('local');
    Storage::disk('local')->put('2026/beach.jpg', 'x');

    $asset = tap(Facades\AssetContainer::make('photos')->disk('local'))->save()->makeAsset('2026/beach.jpg');
    $asset->save();

    $message = function () {

        $message = (new MessageBuilder(app(ChangeLog::class)->all()))->build(withAuthor: false);

        Cache::forget(ChangeLog::KEY);

        return $message;

    };

    $message();

    $asset->rename('sea');
    expect($message())->toBe('Rename "beach.jpg" to "sea.jpg" (photos)');

    $asset->move('2027');
    expect($message())->toBe('Move "sea.jpg" to "2027" (photos)');

    $asset->set('alt', 'The sea')->save();
    expect($message())->toBe('Update "sea.jpg" (photos): alt');

    $asset->rename('ocean');
    $asset->set('alt', 'The ocean')->save();
    expect($message())->toBe('Rename "sea.jpg" to "ocean.jpg" (photos)');

});

test('an asset that is added and renamed before the commit is just added', function () {

    Storage::fake('local');
    Storage::disk('local')->put('beach.jpg', 'x');

    $asset = tap(Facades\AssetContainer::make('photos')->disk('local'))->save()->makeAsset('beach.jpg');

    Cache::forget(ChangeLog::KEY);

    app(ChangeLog::class)->handle(new Events\AssetCreated($asset));
    $asset->rename('sea');

    expect((new MessageBuilder(app(ChangeLog::class)->all()))->build(withAuthor: false))->toBe('Add "sea.jpg" (photos)');

});

test('every kind of content can be recorded and described', function (Closure $event, string $expected) {

    $event = $event();

    Cache::forget(ChangeLog::KEY);

    // handle() swallows errors, so an empty log here means a broken accessor
    app(ChangeLog::class)->handle($event);

    expect((new MessageBuilder(app(ChangeLog::class)->all()))->build(withAuthor: false))->toBe($expected);

})->with([
    'term' => [function () {

        Facades\Taxonomy::make('topics')->save();

        return new Events\TermSaved(Facades\Term::make()->taxonomy('topics')->slug('soda')->data(['title' => 'Soda']));

    }, 'Update "Soda" (topics)'],
    'asset' => [function () {

        $container = tap(Facades\AssetContainer::make('photos')->disk('local'))->save();

        return new Events\AssetDeleted($container->makeAsset('2026/beach.jpg'));

    }, 'Delete "beach.jpg" (photos)'],
    'asset folder' => [function () {

        $container = tap(Facades\AssetContainer::make('photos')->disk('local'))->save();

        return new Events\AssetFolderSaved($container->assetFolder('2026'));

    }, 'Update asset folder "2026"'],
    'asset container' => [fn () => new Events\AssetContainerSaved(Facades\AssetContainer::make('photos')->title('Photos')), 'Update asset container "Photos"'],
    'global set' => [fn () => new Events\GlobalSetSaved(Facades\GlobalSet::make('footer')->title('Footer')), 'Update global set "Footer"'],
    'global values' => [function () {

        $set = tap(Facades\GlobalSet::make('footer')->title('Footer'))->save();
        return new Events\GlobalVariablesSaved($set->makeLocalization('en'));

    }, 'Update global set "Footer"'],
    'navigation' => [fn () => new Events\NavSaved(Facades\Nav::make('main')->title('Main')), 'Update navigation "Main"'],
    'navigation tree' => [function () {

        $nav = tap(Facades\Nav::make('main')->title('Main'))->save();

        return new Events\NavTreeSaved($nav->makeTree('en'));

    }, 'Update navigation "Main"'],
    'page tree' => [function () {

        $collection = tap(Facades\Collection::make('pages')->title('Pages')->structureContents(['root' => false]))->save();

        return new Events\CollectionTreeSaved($collection->structure()->makeTree('en'));

    }, 'Update page tree "Pages"'],
    'collection' => [fn () => new Events\CollectionDeleted(Facades\Collection::make('pages')->title('Pages')), 'Delete collection "Pages"'],
    'taxonomy' => [fn () => new Events\TaxonomySaved(Facades\Taxonomy::make('topics')->title('Topics')), 'Update taxonomy "Topics"'],
    'blueprint' => [fn () => new Events\BlueprintSaved(Facades\Blueprint::make('article')->setContents(['title' => 'Article'])), 'Update blueprint "Article"'],
    'fieldset' => [fn () => new Events\FieldsetSaved(Facades\Fieldset::make('seo')->setContents(['title' => 'SEO'])), 'Update fieldset "SEO"'],
    'form' => [fn () => new Events\FormSaved(Facades\Form::make('contact')->title('Contact')), 'Update form "Contact"'],
    'submission' => [fn () => new Events\SubmissionCreated(tap(Facades\Form::make('contact'))->save()->makeSubmission()), 'Add 1 form submission'],
    'user' => [fn () => new Events\UserDeleted(Facades\User::make()->id('1')->email('a@example.com')), 'Delete 1 user'],
    'user group' => [fn () => new Events\UserGroupSaved(Facades\UserGroup::make()->handle('staff')->title('Staff')), 'Update user group "Staff"'],
    'role' => [fn () => new Events\RoleSaved(Facades\Role::make('editor')->title('Editor')), 'Update role "Editor"'],
    'site' => [fn () => new Events\SiteSaved(Facades\Site::default()), 'Update site "Laravel"'],
    'preferences' => [fn () => new Events\DefaultPreferencesSaved(), 'Update the default preferences'],
    'revision' => [fn () => new Events\RevisionSaved((new \Statamic\Revisions\Revision)->key('collections/pages/en/1')->attributes(['data' => ['title' => 'Contact']])), 'Update revision of "Contact"'],
]);
