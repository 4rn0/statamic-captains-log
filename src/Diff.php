<?php

namespace Arnohoogma\StatamicCaptainsLog;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Statamic\Console\Processes\Git as GitProcess;
use Statamic\Facades\Path;

/**
 * The trimmed diff of one repository, as sent to the AI provider. Form submissions, users and
 * addon settings never make it in, not even their file names.
 */
class Diff
{

    const LIMIT = 12000;

    const FILE_LIMIT = 2000;

    const TEXT = ['yaml', 'yml', 'md', 'markdown', 'json', 'html', 'txt', 'csv', 'textile'];

    public function of($gitRoot, $paths)
    {

        $files = $this->files($gitRoot, $paths);

        if (!$files) {

            return '';

        }

        $output = "Changed files:\n" . collect($files)->map(fn ($status, $file) => $status . ' ' . $file)->implode("\n");

        foreach ($files as $file => $status) {

            if (mb_strlen($output) >= static::LIMIT) {

                break;

            }

            if (!in_array(strtolower(pathinfo($file, PATHINFO_EXTENSION)), static::TEXT)) {

                continue;

            }

            $patch = $status === '??'
                ? $this->contents($gitRoot . '/' . $file)
                : $this->patch($gitRoot, $file);

            if ($patch !== '') {

                $output .= "\n\n=== " . $file . "\n" . Str::limit($patch, static::FILE_LIMIT, "\n[cut]");

            }

        }

        return Str::limit(mb_scrub($output), static::LIMIT, "\n[cut]");

    }

    /**
     * @return array<string, string> path relative to the repository => porcelain status
     */
    private function files($gitRoot, $paths)
    {

        $status = $this->git($gitRoot, array_merge(
            ['status', '--porcelain', '-z', '--untracked-files=all', '--no-renames', '--'],
            collect($paths)->values()->all()
        ));

        $excluded = $this->excluded();
        $files = [];

        foreach (array_filter(explode("\0", (string) $status)) as $line) {

            $file = substr($line, 3);
            $absolute = $this->resolve($gitRoot . '/' . $file);

            if (!Str::startsWith($absolute . '/', $excluded)) {

                $files[$file] = substr($line, 0, 2);

            }

        }

        return $files;

    }

    private function excluded()
    {

        return collect([
            storage_path('forms'),
            config('statamic.stache.stores.form-submissions.directory'),
            base_path('users'),
            config('statamic.stache.stores.users.directory'),
            resource_path('users'),
            config('statamic.users.repositories.file.paths.roles'),
            config('statamic.users.repositories.file.paths.groups'),
            resource_path('addons'),
        ])
            ->filter()
            ->map(fn ($path) => $this->resolve($path) . '/')
            ->unique()
            ->values()
            ->all();

    }

    /**
     * realpath() that also works for deleted files
     */
    private function resolve($path)
    {

        $path = rtrim(Path::tidy($path), '/');
        $real = realpath($path);

        if ($real !== false) {

            return Path::tidy($real);

        }

        $parent = dirname($path);

        return $parent === $path ? $path : rtrim($this->resolve($parent), '/') . '/' . basename($path);

    }

    private function patch($gitRoot, $file)
    {

        $patch = (string) $this->git($gitRoot, ['diff', 'HEAD', '--no-color', '--no-ext-diff', '--no-textconv', '--no-renames', '--unified=1', '--', $file]);
        $start = strpos($patch, "\n@@");

        return $start === false ? '' : substr($patch, $start + 1);

    }

    private function contents($path)
    {

        if (is_link($path) || !is_file($path)) {

            return '';

        }

        return mb_strcut(File::get($path), 0, static::FILE_LIMIT * 2);

    }

    private function git($gitRoot, array $arguments)
    {

        return GitProcess::create($gitRoot)->run(array_merge(
            [config('statamic.git.binary'), '--literal-pathspecs', '-c', 'core.quotePath=false'],
            $arguments
        ));

    }

}
