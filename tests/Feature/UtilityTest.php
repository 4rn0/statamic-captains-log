<?php

use Arnohoogma\StatamicCaptainsLog\Settings;
use Statamic\Facades\User;

beforeEach(function () {

    $this->manually();
    $this->withoutVite();

});

test('the utility page renders for a super user and never shows a key', function () {

    config(['ai.providers.anthropic.key' => 'sk-secret-value']);

    $this->actingAs(User::make()->id('1')->email('a@example.com')->makeSuper())
        ->get(cp_route('utilities.captains-log'))
        ->assertOk()
        ->assertSee('ANTHROPIC_API_KEY')
        ->assertDontSee('sk-secret-value');

});

test('the utility page says whether AI is active', function (array $config, string $expected) {

    config($config);
    $this->settings(['mode' => 'ai']);

    $this->actingAs(User::make()->id('1')->email('a@example.com')->makeSuper())
        ->get(cp_route('utilities.captains-log'))
        ->assertSee($expected);

})->with([
    'no key' => [[], 'AI is not active: there is no API key for anthropic.'],
    'sync queue' => [['ai.providers.anthropic.key' => 'test-key'], 'The queue driver is sync'],
    'active' => [['ai.providers.anthropic.key' => 'test-key', 'statamic.git.queue_connection' => 'database'], 'AI is active.'],
]);

test('the utility page shows what the next commit will say', function () {

    $page = fn () => $this->actingAs(User::make()->id('1')->email('a@example.com')->makeSuper())
        ->get(cp_route('utilities.captains-log'));

    $page()->assertOk()->assertDontSee('pre-wrap');

    expect(Settings::blueprint()->field('pending'))->toBeNull();

    $this->entry('<b>Contact</b>');
    $this->entry('Party', 'events');

    $page()->assertOk()->assertSee('pre-wrap');

    expect(Settings::blueprint()->field('pending')->get('html'))->toBe(implode("\n", [
        '<pre style="white-space: pre-wrap">Add &quot;&lt;b&gt;Contact&lt;/b&gt;&quot; (pages), &quot;Party&quot; (events)',
        '',
        '- Add &quot;&lt;b&gt;Contact&lt;/b&gt;&quot; (pages)',
        '- Add &quot;Party&quot; (events)</pre>',
    ]));

    $this->settings(['enabled' => false]);

    expect(Settings::blueprint()->field('pending'))->toBeNull();

});

test('settings are saved', function () {

    $this->actingAs(User::make()->id('1')->email('a@example.com')->makeSuper())
        ->patchJson(cp_route('utilities.captains-log.update'), [
            'enabled' => true,
            'mode' => 'ai',
            'provider' => 'openai',
            'model' => null,
            'instructions' => 'Short',
        ])
        ->assertOk();

    expect(Settings::all())->toBe([
        'enabled' => true,
        'mode' => 'ai',
        'provider' => 'openai',
        'model' => '',
        'instructions' => 'Short',
    ]);

});

test('a user without the permission gets nothing', function () {

    $this->actingAs(User::make()->id('2')->email('b@example.com'))
        ->getJson(cp_route('utilities.captains-log'))
        ->assertForbidden();

});
