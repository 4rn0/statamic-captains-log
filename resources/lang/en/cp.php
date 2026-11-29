<?php

return [

    'description' => 'Clear commit messages for the Git integration.',
    'enabled' => 'Enabled',
    'enabled_instructions' => 'Turned off, Statamic writes its own commit messages.',
    'mode' => 'Mode',
    'mode_instructions' => 'Rules builds the message from what changed. AI asks a provider to summarise the changes and falls back to rules when that fails. AI never makes a save wait: it runs in the queue, or on the command line. Without a worker, use the deferred connection or a scheduled statamic:git:commit.',
    'mode_rules' => 'Rules',
    'mode_ai' => 'AI',
    'ai_active' => 'AI is active.',
    'ai_no_key' => 'AI is not active: there is no API key for :provider.',
    'ai_sync' => 'The queue driver is sync: AI is only used for commits from the command line, saves in the control panel get rules.',
    'ai_last_ok' => 'Last summary: :time.',
    'ai_last_failed' => 'The last attempt failed, :time: :error',
    'pending' => 'Next commit',
    'pending_instructions' => 'The message the rules give the changes since the last commit, without the author.',
    'pending_ai' => 'In AI mode the provider rewrites it when the commit runs in the queue or on the command line. The Commit button of the Git utility always uses the rules.',
    'ai' => 'AI',
    'privacy' => 'In AI mode the provider receives: the list of changes (titles, collection names and the handles of changed fields), the names of the changed files, a trimmed diff of the text files among them and your style instructions. It never receives form submissions, users, roles, groups, addon settings or author names.',
    'provider' => 'Provider',
    'keys' => 'API keys come from your .env file. Found: :keys. Bedrock, openai-compatible and Ollama are not checked.',
    'no_keys' => 'API keys come from your .env file, for example ANTHROPIC_API_KEY or OPENAI_API_KEY. None found. Bedrock, openai-compatible and Ollama are not checked.',
    'model' => 'Model',
    'model_instructions' => 'Leave empty for the cheapest text model of the provider.',
    'instructions' => 'Style instructions',
    'instructions_instructions' => 'Optional, for example: use Conventional Commits.',

];
