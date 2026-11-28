# Changelog

## 1.0.0

- Commit messages that name what was created, updated and deleted, also for delayed, batched and scheduled commits.
- Optional AI summaries through laravel/ai, with the rule-based message as fallback. Works with a queue worker, the deferred connection and a scheduled commit.
- Settings on a utility page in the control panel; API keys stay in `.env`.
- Quotes, apostrophes and line breaks in titles survive the commit.
