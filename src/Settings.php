<?php

namespace Arnohoogma\StatamicCaptainsLog;

use Statamic\Facades\Addon;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Site;
use Statamic\Facades\YAML;

class Settings
{

    const PACKAGE = '4rn0/statamic-captains-log';

    const DEFAULTS = [
        'enabled' => true,
        'mode' => 'rules',
        'provider' => 'anthropic',
        'model' => '',
        'instructions' => '',
    ];

    /**
     * Provider => the variable laravel/ai reads its key from; null when it works without one
     */
    const PROVIDERS = [
        'anthropic' => 'ANTHROPIC_API_KEY',
        'openai' => 'OPENAI_API_KEY',
        'gemini' => 'GEMINI_API_KEY',
        'mistral' => 'MISTRAL_API_KEY',
        'groq' => 'GROQ_API_KEY',
        'deepseek' => 'DEEPSEEK_API_KEY',
        'xai' => 'XAI_API_KEY',
        'cohere' => 'COHERE_API_KEY',
        'openrouter' => 'OPENROUTER_API_KEY',
        'azure' => 'AZURE_OPENAI_API_KEY',
        'bedrock' => null,
        'openai-compatible' => null,
        'ollama' => null,
    ];

    public static function all()
    {

        $settings = static::DEFAULTS;
        $saved = Addon::get(static::PACKAGE)?->settings()->raw() ?? [];

        foreach ($settings as $key => $default) {

            if (array_key_exists($key, $saved)) {

                $settings[$key] = is_bool($default)
                    ? filter_var($saved[$key], FILTER_VALIDATE_BOOLEAN)
                    : (string) $saved[$key];

            }

        }

        return $settings;

    }

    public static function get($key)
    {

        return static::all()[$key];

    }

    public static function save(array $values)
    {

        Addon::get(static::PACKAGE)->settings()->set(array_intersect_key($values, static::DEFAULTS))->save();

    }

    public static function delete()
    {

        Addon::get(static::PACKAGE)->settings()->delete();

    }

    /**
     * The language of the messages: the one Statamic uses for its own, or that of the default site
     */
    public static function locale()
    {

        return config('statamic.git.locale') ?: Site::default()->lang();

    }

    public static function hasKey($provider)
    {

        return static::PROVIDERS[$provider] === null || filled(config('ai.providers.' . $provider . '.key'));

    }

    /**
     * The form on the utility page. Not registered as Statamic's addon settings blueprint: that
     * would add a second settings screen under Tools > Addons.
     */
    public static function blueprint()
    {

        $contents = YAML::file(__DIR__ . '/../resources/settings.yaml')->parse();

        $keys = collect(static::PROVIDERS)
            ->filter()
            ->filter(fn ($variable, $provider) => static::hasKey($provider));

        foreach ($contents['tabs']['main']['sections'] as &$section) {

            foreach ($section['fields'] as &$field) {

                if ($field['handle'] === 'mode' && static::get('mode') === 'ai') {

                    $status = match (true) {
                        !static::hasKey(static::get('provider')) => 'ai_no_key',
                        !Summarizer::queued() => 'ai_sync',
                        default => 'ai_active',
                    };

                    $field['field']['instructions'] = __('captainslog::cp.mode_instructions')
                        . "\n\n" . __('captainslog::cp.' . $status, ['provider' => static::get('provider')]);

                }

                if ($field['handle'] === 'provider') {

                    $field['field']['options'] = array_combine(array_keys(static::PROVIDERS), array_keys(static::PROVIDERS));
                    $field['field']['instructions'] = $keys->isEmpty()
                        ? __('captainslog::cp.no_keys')
                        : __('captainslog::cp.keys', ['keys' => $keys->implode(', ')]);

                }

            }

        }

        return Blueprint::make('captainslog')->setContents($contents);

    }

}
