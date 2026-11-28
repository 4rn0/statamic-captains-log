<?php

namespace Arnohoogma\StatamicCaptainsLog;

use Arnohoogma\StatamicCaptainsLog\Http\Controllers\CaptainsLogController;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Statamic\Facades\Utility;
use Statamic\Git\CommitJob;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{

    // Settings live in the control panel; translations are loaded in bootAddon().
    protected $config = false;
    protected $translations = false;

    public function register()
    {

        parent::register();

        $this->app->bind(\Statamic\Git\Git::class, CaptainsLogGit::class);

        // Not in boot: Statamic's Git listeners register there, and with a sync queue they commit
        // straight away. The change has to be recorded before that.
        Event::listen(array_keys(ChangeLog::EVENTS), [ChangeLog::class, 'handle']);

        Event::listen(JobProcessing::class, fn ($event) => Summarizer::$inCommitJob = $event->job->resolveName() === CommitJob::class);
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], function () {

            Summarizer::$inCommitJob = false;

        });

    }

    public function bootAddon()
    {

        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'captainslog');
        $this->publishes([__DIR__ . '/../resources/lang' => lang_path('vendor/captainslog')], 'captainslog-lang');

        Utility::extend(function () {

            Utility::register('captains_log')
                ->title("Captain's Log")
                ->navTitle("Captain's Log")
                ->description(__('captainslog::cp.description'))
                ->icon('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4.5A1.5 1.5 0 0 1 6.5 3H19v15H6.5A1.5 1.5 0 0 0 5 19.5zm0 15A1.5 1.5 0 0 0 6.5 21H19v-3M9 7.5h6M9 11h4"/></svg>')
                ->action([CaptainsLogController::class, 'index'])
                ->routes(fn ($router) => $router->patch('/', [CaptainsLogController::class, 'update'])->name('update'));

        });

    }

}
