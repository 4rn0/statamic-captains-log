<?php

namespace Arnohoogma\StatamicCaptainsLog;

use Illuminate\Support\Facades\Log;
use Statamic\Git\Git;

/**
 * Statamic\Git\Git with a better message. Everything here is internal API of Statamic: the CI
 * matrix is what tells us when it moves.
 */
class CaptainsLogGit extends Git
{

    private $changes = [];

    public function commit($message = null)
    {

        $log = app(ChangeLog::class);

        $this->changes = rescue(fn () => Settings::get('enabled') ? $log->all() : [], []);

        parent::commit($message);

        rescue(fn () => $log->forget($this->changes));

    }

    protected function runConfiguredCommands($gitRoot, $paths, $message)
    {

        parent::runConfiguredCommands($gitRoot, $paths, $this->describe($gitRoot, $paths, $message));

    }

    protected function getCommandContext($paths, $message)
    {

        $context = parent::getCommandContext($paths, $message);

        if (rescue(fn () => Settings::get('enabled'), false) && $this->messageIsDoubleQuoted()) {

            // Inside double quotes the shell only interprets these four.
            $context['message'] = str_replace(['\\', '"', '$', '`', "\0"], ['\\\\', '\\"', '\\$', '\\`', ''], $message);

        }

        return $context;

    }

    private function describe($gitRoot, $paths, $original)
    {

        if (!$this->changes) {

            return $original;

        }

        try {

            // Entry titles end up in a shell command: only with a template we can escape for.
            if (!$this->messageIsDoubleQuoted()) {

                Log::warning("Captain's Log kept Statamic's commit message: it needs \"{{ message }}\" in double quotes in statamic.git.commands, and does not run on Windows.");

                return $original;

            }

            // Statamic 6 adds these when several users saved during the dispatch delay.
            $trailers = preg_match('/\n\n((?:Co-Authored-By: [^\n]*(?:\n|$))+)$/', $original, $matches)
                ? rtrim($matches[1])
                : null;

            $builder = new MessageBuilder($this->changes, Settings::locale());
            $message = $builder->build(withAuthor: $trailers === null, committer: $this->gitUserName());

            if (Summarizer::available()) {

                $message = $this->summarize($gitRoot, $paths, $builder, $message);

            }

            return $trailers ? $message . "\n\n" . $trailers : $message;

        }
        catch (\Throwable $e) {

            Log::warning("Captain's Log kept Statamic's commit message: " . $e->getMessage());

            return $original;

        }

    }

    private function summarize($gitRoot, $paths, MessageBuilder $builder, $fallback)
    {

        try {

            $diff = app(Diff::class)->of($gitRoot, $paths);

            // Only excluded files changed (submissions, users, addon settings): nothing to summarise.
            return $diff === '' ? $fallback : app(Summarizer::class)->summarize($builder->lines(), $diff);

        }
        catch (\Throwable $e) {

            Log::warning("Captain's Log could not get an AI summary: " . $e->getMessage());

            return $fallback;

        }

    }

    private function messageIsDoubleQuoted()
    {

        if (PHP_OS_FAMILY === 'Windows') {

            return false;

        }

        return collect(config('statamic.git.commands'))
            ->filter(fn ($command) => preg_match('/\{\{[^}]*\bmessage\b/', $command))
            ->every(fn ($command) => !str_contains($command, "'")
                && preg_match_all('/\{\{[^}]*\bmessage\b/', $command) === preg_match_all('/(?<!\\\\)"\{\{\s*message\s*\}\}"/', $command));

    }

}
