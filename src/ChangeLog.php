<?php

namespace Arnohoogma\StatamicCaptainsLog;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Statamic\Events;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Statamic;

/**
 * What changed since the last commit, kept in the cache
 */
class ChangeLog
{

    const KEY = 'captains-log::changes';

    const LOCK = 'captains-log::lock';

    /**
     * Event => [type, action, event property]
     */
    const EVENTS = [
        Events\EntryCreating::class => ['entry', 'created', 'entry'],
        Events\EntryCreated::class => ['entry', 'created', 'entry'],
        Events\EntrySaved::class => ['entry', 'saved', 'entry'],
        Events\EntryScheduleReached::class => ['entry', 'saved', 'entry'],
        Events\EntryDeleted::class => ['entry', 'deleted', 'entry'],
        Events\TermCreated::class => ['term', 'created', 'term'],
        Events\TermSaved::class => ['term', 'saved', 'term'],
        Events\TermDeleted::class => ['term', 'deleted', 'term'],
        Events\AssetCreated::class => ['asset', 'created', 'asset'],
        Events\AssetSaved::class => ['asset', 'saved', 'asset'],
        Events\AssetReuploaded::class => ['asset', 'saved', 'asset'],
        Events\AssetDeleted::class => ['asset', 'deleted', 'asset'],
        Events\AssetFolderSaved::class => ['folder', 'saved', 'folder'],
        Events\AssetFolderDeleted::class => ['folder', 'deleted', 'folder'],
        Events\AssetContainerCreated::class => ['container', 'created', 'container'],
        Events\AssetContainerSaved::class => ['container', 'saved', 'container'],
        Events\AssetContainerDeleted::class => ['container', 'deleted', 'container'],
        Events\BlueprintCreated::class => ['blueprint', 'created', 'blueprint'],
        Events\BlueprintSaved::class => ['blueprint', 'saved', 'blueprint'],
        Events\BlueprintReset::class => ['blueprint', 'saved', 'blueprint'],
        Events\BlueprintDeleted::class => ['blueprint', 'deleted', 'blueprint'],
        Events\FieldsetCreated::class => ['fieldset', 'created', 'fieldset'],
        Events\FieldsetSaved::class => ['fieldset', 'saved', 'fieldset'],
        Events\FieldsetReset::class => ['fieldset', 'saved', 'fieldset'],
        Events\FieldsetDeleted::class => ['fieldset', 'deleted', 'fieldset'],
        Events\CollectionCreated::class => ['collection', 'created', 'collection'],
        Events\CollectionSaved::class => ['collection', 'saved', 'collection'],
        Events\CollectionDeleted::class => ['collection', 'deleted', 'collection'],
        Events\CollectionTreeSaved::class => ['tree', 'saved', 'tree'],
        Events\CollectionTreeDeleted::class => ['tree', 'deleted', 'tree'],
        Events\TaxonomyCreated::class => ['taxonomy', 'created', 'taxonomy'],
        Events\TaxonomySaved::class => ['taxonomy', 'saved', 'taxonomy'],
        Events\TaxonomyDeleted::class => ['taxonomy', 'deleted', 'taxonomy'],
        Events\GlobalSetCreated::class => ['global', 'created', 'globals'],
        Events\GlobalSetSaved::class => ['global', 'saved', 'globals'],
        Events\GlobalSetDeleted::class => ['global', 'deleted', 'globals'],
        Events\GlobalVariablesSaved::class => ['global', 'saved', 'variables'],
        Events\GlobalVariablesDeleted::class => ['global', 'saved', 'variables'],
        Events\NavCreated::class => ['nav', 'created', 'nav'],
        Events\NavSaved::class => ['nav', 'saved', 'nav'],
        Events\NavDeleted::class => ['nav', 'deleted', 'nav'],
        Events\NavTreeSaved::class => ['nav', 'saved', 'tree'],
        Events\NavTreeDeleted::class => ['nav', 'saved', 'tree'],
        Events\FormCreated::class => ['form', 'created', 'form'],
        Events\FormSaved::class => ['form', 'saved', 'form'],
        Events\FormDeleted::class => ['form', 'deleted', 'form'],
        Events\SubmissionCreated::class => ['submission', 'created', 'submission'],
        Events\SubmissionSaved::class => ['submission', 'saved', 'submission'],
        Events\SubmissionDeleted::class => ['submission', 'deleted', 'submission'],
        Events\UserCreated::class => ['user', 'created', 'user'],
        Events\UserSaved::class => ['user', 'saved', 'user'],
        Events\UserDeleted::class => ['user', 'deleted', 'user'],
        Events\UserGroupSaved::class => ['group', 'saved', 'group'],
        Events\UserGroupDeleted::class => ['group', 'deleted', 'group'],
        Events\RoleSaved::class => ['role', 'saved', 'role'],
        Events\RoleDeleted::class => ['role', 'deleted', 'role'],
        Events\SiteCreated::class => ['site', 'created', 'site'],
        Events\SiteSaved::class => ['site', 'saved', 'site'],
        Events\SiteDeleted::class => ['site', 'deleted', 'site'],
        Events\RevisionSaved::class => ['revision', 'saved', 'revision'],
        Events\RevisionDeleted::class => ['revision', 'deleted', 'revision'],
        Events\AddonSettingsSaved::class => ['addon', 'saved', 'settings'],
        Events\DefaultPreferencesSaved::class => ['preferences', 'saved', null],
    ];

    /**
     * Types whose name is personal data
     */
    const ANONYMOUS = ['user', 'submission'];

    /**
     * Returns nothing: a returned false would cancel a *Creating event.
     */
    public function handle($event)
    {

        try {

            if (!config('statamic.git.enabled') || !Statamic::pro() || !Settings::get('enabled')) {

                return;

            }

            [$type, $action, $property] = static::EVENTS[get_class($event)];

            // Two requests saving at once would overwrite each other's record.
            Cache::lock(static::LOCK, 10)->block(5, fn () => $this->record($type, $action, $property ? $event->{$property} : null));

        }
        catch (\Throwable $e) {

            Log::warning("Captain's Log could not record a change: " . $e->getMessage());

        }

    }

    public function all()
    {

        // A save that was cancelled after EntryCreating leaves a record of an entry that never came to exist.
        return array_filter(Cache::get(static::KEY, []), fn ($change) => ($change['slug'] ?? null) === null
            || Entry::query()->where('collection', $change['container'])->where('site', $change['site'])->where('slug', $change['slug'])->count());

    }

    /**
     * Forget the records of a snapshot; one that changed in the meantime stays
     */
    public function forget(array $snapshot)
    {

        Cache::lock(static::LOCK, 10)->block(5, function () use ($snapshot) {

            $changes = collect($this->all())
                ->reject(fn ($change, $key) => isset($snapshot[$key]) && $snapshot[$key]['token'] === $change['token']);

            Cache::forever(static::KEY, $changes->all());

        });

    }

    private function record($type, $action, $item)
    {

        $container = $this->container($type, $item);
        $site = in_array($type, ['entry', 'tree']) ? $item->locale() : null;
        $id = $this->identifier($type, $item);
        $changes = Cache::get(static::KEY, []);
        $pending = null;

        if ($type === 'entry') {

            // A new entry has no id yet while it is being created.
            $pending = implode(':', [$type, $container, $site, $item->slug()]);

        }

        $key = $id === null ? $pending : $type . ':' . $id;
        $previous = $changes[$key] ?? ($pending ? $changes[$pending] ?? null : null);

        if ($pending && $key !== $pending) {

            unset($changes[$pending]);

        }

        $title = in_array($type, static::ANONYMOUS) ? null : $this->title($type, $item);
        $fields = $action === 'saved' && in_array($type, ['entry', 'asset'])
            ? array_values(array_unique(array_merge($previous['fields'] ?? [], $this->fields($type, $item))))
            : [];
        $to = null;
        $was = null;

        if ($type === 'asset' && $action === 'saved' && $item->getOriginal('path') !== $item->path()) {

            // The id of an asset is its path: the record under the old one moves along.
            $former = $type . ':' . $container . '::' . $item->getOriginal('path');
            $previous = $changes[$former] ?? null;

            unset($changes[$former]);

            if (($previous['action'] ?? null) !== 'created') {

                $action = dirname($item->getOriginal('path')) === dirname($item->path()) ? 'renamed' : 'moved';
                $title = basename($item->getOriginal('path'));
                $to = $action === 'renamed' ? $item->basename() : $item->folder();

            }

        }

        if ($action === 'saved' && in_array($previous['action'] ?? null, ['created', 'renamed', 'moved'])) {

            $action = $previous['action'];

            if ($action !== 'created') {

                $title = $previous['title'];
                $to = $previous['to'];

            }

        }

        if ($type === 'entry') {

            // Compared with how the entry was before the first save of this batch.
            $was = $previous ? ($previous['was'] ?? null) : $item->getOriginal('published');

            if ($action === 'saved' && $was !== null && $was !== $item->published()) {

                $action = $item->published() ? 'published' : 'unpublished';

            }

        }

        $changes[$key] = [
            'type' => $type,
            'action' => $action,
            'title' => $title,
            'container' => $container,
            'site' => $site,
            'user' => User::current()?->name(),
            'token' => Str::random(8),
            'fields' => $fields,
            'to' => $to,
            'was' => $was,
            'slug' => $key === $pending ? $item->slug() : null,
        ];

        Cache::forever(static::KEY, $changes);

    }

    /**
     * Saving a global set or a navigation also saves its values or tree: one key for both
     */
    private function identifier($type, $item)
    {

        return match ($type) {
            'entry', 'term', 'asset', 'user', 'submission' => $item->id(),
            'folder' => $item->container()->handle() . '/' . $item->path(),
            'tree' => $item->handle() . ':' . $item->locale(),
            'blueprint' => $item->namespace() . '.' . $item->handle(),
            'revision' => $item->key(),
            'addon' => $item->addon()->id(),
            'preferences' => 'default',
            default => $item->handle(),
        };

    }

    private function container($type, $item)
    {

        return match ($type) {
            'entry' => $item->collectionHandle(),
            'term' => $item->taxonomyHandle(),
            'asset' => $item->containerHandle(),
            'folder' => $item->container()->handle(),
            'submission' => $item->form()->handle(),
            'tree' => $item->handle(),
            default => null,
        };

    }

    /**
     * Handles of the fields that differ from how the item was loaded
     */
    private function fields($type, $item)
    {

        if ($type === 'asset') {

            $current = $item->data()->all();
            $original = $item->getOriginal('data');

        }
        else {

            $current = $item->getCurrentDirtyStateAttributes();
            $original = $item->getOriginal();

            // An entry that was not loaded from the Stache has nothing to compare with.
            if (!$original) {

                return [];

            }

        }

        return collect($current)
            ->keys()
            ->merge(array_keys($original))
            ->unique()
            ->diff(['collection', 'locale', 'origin', 'path', 'published', 'updated_by'])
            ->filter(fn ($field) => ($current[$field] ?? null) !== ($original[$field] ?? null))
            ->values()
            ->all();

    }

    private function title($type, $item)
    {

        $title = match ($type) {
            'entry' => $item->value('title') ?? $item->slug(),
            'asset' => $item->basename(),
            'folder' => $item->path(),
            'site' => $item->name(),
            'tree' => $item->collection()->title(),
            'nav' => method_exists($item, 'structure') ? $item->structure()->title() : $item->title(),
            'revision' => $item->attributes()['data']['title'] ?? null,
            'preferences' => null,
            'addon' => $item->addon()->name(),
            default => $item->title(),
        };

        return $title === null ? null : (string) $title;

    }

}
