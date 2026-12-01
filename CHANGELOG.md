# Changelog

## 1.1.1

- An entry whose creation was cancelled by another listener is no longer named in the next commit.

## 1.1.0

- Publishing and unpublishing an entry, and renaming and moving an asset, are named as such instead of as an update: `Publish "News" (pages)`, `Rename "beach.jpg" to "sea.jpg" (photos)`.
- An update of an entry or asset names the fields that changed: `Update "Crew" (pages): rank, bio`.
- The utility page shows what the next commit will say when changes are waiting: with a dispatch delay, a scheduled commit or commits by hand.
- Text of your own next to the message keeps working: with `commit -m "[BOT] {{ message }}"`, the prefix Statamic's docs suggest against deploy loops, Captain's Log used to fall back to Statamic's message.
- In AI mode the utility page says how the last attempt went: when the last summary was written, or the error the provider gave.
- The provider, model and style instructions are only shown in AI mode.

## 1.0.0

- Commit messages that name what was created, updated and deleted, also for delayed, batched and scheduled commits.
- Optional AI summaries through laravel/ai, with the rule-based message as fallback. Works with a queue worker, the deferred connection and a scheduled commit.
- Settings on a utility page in the control panel; API keys stay in `.env`.
- Quotes, apostrophes and line breaks in titles survive the commit.
