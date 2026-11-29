<?php

namespace Tests;

use Arnohoogma\StatamicCaptainsLog\ChangeLog;
use Arnohoogma\StatamicCaptainsLog\ServiceProvider;
use Arnohoogma\StatamicCaptainsLog\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;
use Symfony\Component\Process\Process;

abstract class TestCase extends AddonTestCase
{

    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * A throwaway repository; the only place the tests commit
     */
    protected $repo;

    protected function getPackageProviders($app)
    {

        // Package discovery does this in a real site
        return array_merge(parent::getPackageProviders($app), [\Laravel\Ai\AiServiceProvider::class]);

    }

    protected function getEnvironmentSetUp($app)
    {

        parent::getEnvironmentSetUp($app);

        $this->repo = sys_get_temp_dir() . '/captains-log-' . bin2hex(random_bytes(6));

        mkdir($this->repo . '/content', 0777, true);
        mkdir($this->repo . '/forms', 0777, true);

        $this->git('init', '-q');
        $this->git('-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '-q', '--allow-empty', '-m', 'Initial');

        // As a real cache store does: the Stache hands out a copy, not the instance being saved.
        $app['config']->set('cache.stores.array.serialize', true);

        $app['config']->set('statamic.editions.pro', true);
        $app['config']->set('statamic.git.enabled', true);
        $app['config']->set('statamic.git.automatic', true);
        $app['config']->set('statamic.git.push', false);
        $app['config']->set('statamic.git.paths', [$this->repo . '/content', $this->repo . '/forms']);

    }

    protected function tearDown(): void
    {

        // Settings saved in a test land in resources/addons/ of the testbench skeleton
        Settings::delete();

        File::deleteDirectory($this->repo);

        parent::tearDown();

    }

    /**
     * Save settings without that save showing up in the change log
     */
    public function settings(array $values)
    {

        $automatic = config('statamic.git.automatic');
        config(['statamic.git.automatic' => false]);

        Settings::save($values);
        Cache::forget(ChangeLog::KEY);

        config(['statamic.git.automatic' => $automatic]);

    }

    /**
     * Save without committing, then commit by hand as the CP button does
     */
    public function manually()
    {

        config(['statamic.git.automatic' => false]);

    }

    public function entry($title, $collection = 'pages')
    {

        if (!Collection::findByHandle($collection)) {

            $changes = Cache::get(ChangeLog::KEY, []);
            Collection::make($collection)->save();
            Cache::forever(ChangeLog::KEY, $changes);

        }

        $this->touchContent('content/' . $collection . '/' . md5($title) . '.md', "---\ntitle: " . bin2hex(random_bytes(4)) . "\n---\n");

        $entry = Entry::make()->collection($collection)->slug(md5($title))->data(['title' => $title]);
        $entry->save();

        return $entry;

    }

    public function git(...$arguments)
    {

        $process = new Process(array_merge(['git'], $arguments), $this->repo);
        $process->mustRun();

        return rtrim($process->getOutput(), "\n");

    }

    public function lastMessage()
    {

        return $this->git('log', '-1', '--format=%B');

    }

    public function touchContent($path = 'content/file.yaml', $contents = null)
    {

        File::ensureDirectoryExists(dirname($this->repo . '/' . $path));
        File::put($this->repo . '/' . $path, $contents ?? 'title: ' . bin2hex(random_bytes(4)) . "\n");

    }

}
