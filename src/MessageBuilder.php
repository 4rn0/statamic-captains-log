<?php

namespace Arnohoogma\StatamicCaptainsLog;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * Change records => subject line, plus a bullet list for batches
 */
class MessageBuilder
{

    const SUBJECT = 72;

    // A longer list does not fit in the shell argument the message travels in.
    const LINES = 50;

    const ACTIONS = ['saved', 'published', 'unpublished', 'renamed', 'moved', 'created', 'deleted'];

    private $changes;
    private $locale;

    public function __construct(array $changes, $locale = 'en')
    {

        $this->changes = $this->withoutNoise(collect($changes)->values());
        $language = substr($locale, 0, 2);
        $this->locale = Lang::has('captainslog::commit.saved', $language, false) ? $language : 'en';

    }

    /**
     * @param bool $withAuthor false when the commit has Co-Authored-By trailers
     * @param string|null $committer the Git author: not repeated in the subject
     */
    public function build($withAuthor = true, $committer = null)
    {

        $subject = $this->subject($withAuthor, $committer);

        if ($this->changes->count() < 2) {

            return $subject;

        }

        return $subject . "\n\n" . implode("\n", $this->lines());

    }

    /**
     * One bullet per change
     */
    public function lines()
    {

        $sites = $this->changes->pluck('site')->filter()->unique()->count() > 1;

        $lines = $this->changes
            ->sortBy(fn ($change) => array_search($change['action'], static::ACTIONS))
            ->map(function ($change) use ($sites) {

                $line = '- ' . Str::ucfirst($this->clause($change['action'], $this->item($change))) . $this->fields($change);

                return $sites && $change['site'] ? $line . ' [' . $change['site'] . ']' : $line;

            })
            ->values();

        if ($lines->count() > static::LINES) {

            $lines = $lines
                ->take(static::LINES)
                ->push('- ' . $this->trans('more', ['count' => $lines->count() - static::LINES]));

        }

        return $lines->all();

    }

    private function subject($withAuthor, $committer)
    {

        $users = $this->changes->pluck('user')->filter()->unique();
        $author = $withAuthor && $users->count() === 1 && $users->first() !== $committer
            ? ' - ' . $this->trans('by', ['user' => $this->clean($users->first())])
            : '';

        $groups = $this->changes
            ->sortBy(fn ($change) => array_search($change['action'], static::ACTIONS))
            ->groupBy(fn ($change) => implode('|', [$change['action'], $change['type'], $change['container']]));

        $named = $this->join($groups->map(fn ($group) => [
            $group->first()['action'],
            $group->count() === 1 ? $this->item($group->first()) : $this->count($group),
        ]));

        $counted = $this->join($groups->map(fn ($group) => [$group->first()['action'], $this->count($group)]));

        $totals = $this->join($this->changes
            ->groupBy('action')
            ->sortBy(fn ($group, $action) => array_search($action, static::ACTIONS))
            ->map(fn ($group, $action) => [$action, $this->choice('items', $group->count())]));

        $candidates = [$named . $author, $named];

        if ($this->changes->count() > 1) {

            array_push($candidates, $counted . $author, $counted, $totals . $author, $totals);

        }
        else {

            // One change has no list below it to name the fields in.
            array_unshift($candidates, $named . $this->fields($this->changes->first()) . $author);

        }

        foreach ($candidates as $candidate) {

            if (mb_strlen($candidate) <= static::SUBJECT) {

                return $candidate;

            }

        }

        // One change with a long title: shorten the title, not the sentence.
        $change = $this->changes->first();
        $excess = mb_strlen($named) - static::SUBJECT;
        $change['title'] = Str::limit($this->clean($change['title']), max(1, mb_strlen($this->clean($change['title'])) - $excess - 3), '...');

        $subject = Str::ucfirst($this->clause($change['action'], $this->item($change)));

        return mb_strlen($subject) > static::SUBJECT ? Str::limit($subject, static::SUBJECT - 3, '...') : $subject;

    }

    /**
     * Leaves out what comes along with something else: creating or deleting entries saves the
     * tree, the control panel saves a user for every changed preference, and publishing an entry
     * saves a revision
     */
    private function withoutNoise($changes)
    {

        $restructured = $changes
            ->where('type', 'entry')
            ->whereIn('action', ['created', 'deleted'])
            ->pluck('container');

        $noise = fn ($change) => $change['type'] === 'revision' || ($change['type'] === 'user' && $change['action'] === 'saved');
        $more = $changes->contains(fn ($change) => !$noise($change));

        return $changes
            ->reject(fn ($change) => $change['type'] === 'tree' && $restructured->contains($change['container']))
            ->reject(fn ($change) => $more && $noise($change))
            ->values();

    }

    private function join($clauses)
    {

        // The same verb is not repeated: "Update a, b, add c"
        $sentence = $clauses
            ->values()
            ->groupBy(0)
            ->map(fn ($group, $action) => $this->clause($action, $group->pluck(1)->implode(', ')))
            ->implode(', ');

        return Str::ucfirst($sentence);

    }

    private function clause($action, $items)
    {

        return $this->trans($action, ['items' => $items]);

    }

    private function item($change)
    {

        if ($change['title'] === null) {

            return $this->choice('type_' . $change['type'], 1);

        }

        $title = '"' . $this->clean($change['title']) . '"';

        if ($change['to'] ?? null) {

            $title = $this->trans('to', ['item' => $title, 'target' => '"' . $this->clean($change['to']) . '"']);

        }

        if (in_array($change['type'], ['entry', 'term', 'asset'])) {

            return $title . ' (' . $change['container'] . ')';

        }

        return $this->trans('named_' . $change['type'], ['title' => $title]);

    }

    /**
     * ": title, content" after an update. Records written before 1.1 have no fields.
     */
    private function fields($change)
    {

        if ($change['action'] !== 'saved' || empty($change['fields'])) {

            return '';

        }

        return ': ' . $this->clean(implode(', ', $change['fields']));

    }

    private function count($group)
    {

        $first = $group->first();

        // "2 events" reads better than "2 entries"
        if (in_array($first['type'], ['entry', 'term']) && $group->count() > 1) {

            return $group->count() . ' ' . $first['container'];

        }

        return $this->choice('type_' . $first['type'], $group->count());

    }

    private function clean($text)
    {

        return trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', (string) $text));

    }

    private function trans($key, $replace = [])
    {

        return __('captainslog::commit.' . $key, $replace, $this->locale);

    }

    private function choice($key, $count)
    {

        return trans_choice('captainslog::commit.' . $key, $count, ['count' => $count], $this->locale);

    }

}
