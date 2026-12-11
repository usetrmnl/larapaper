<?php

use App\Mcp\Servers\McpServer;
use App\Mcp\Tools\CheckRecipeMarkupTool;
use App\Mcp\Tools\CreateRecipeTool;
use App\Mcp\Tools\DeleteRecipeTool;
use App\Mcp\Tools\GetRecipeTool;
use App\Mcp\Tools\ListRecipesTool;
use App\Mcp\Tools\PatchRecipeMarkupTool;
use App\Mcp\Tools\RenderRecipeTool;
use App\Mcp\Tools\UpdateRecipeMarkupTool;
use App\Mcp\Tools\UpdateRecipeSettingsTool;
use App\Models\Plugin;
use App\Models\User;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\ObjectSchema;
use Laravel\Sanctum\Sanctum;
use OffloadProject\Toggle\Facades\Toggle;

beforeEach(function (): void {
    Toggle::enable('mcp');
});

test('list recipes returns only the authenticated users recipes', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $recipe = Plugin::factory()->for($user)->create(['name' => 'My Recipe']);
    Plugin::factory()->for($otherUser)->create(['name' => 'Other Recipe']);
    Plugin::factory()->for($user)->imageWebhook()->create(['name' => 'Native Plugin']);

    McpServer::actingAs($user)
        ->tool(ListRecipesTool::class)
        ->assertOk()
        ->assertSee((string) $recipe->id)
        ->assertSee('My Recipe')
        ->assertDontSee('Other Recipe');
});

test('get recipe returns full recipe details for the owner', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => '<div>Full</div>',
        'render_markup_shared' => '{% comment %}shared{% endcomment %}',
        'markup_language' => 'liquid',
        'framework_version' => '3.1.0',
    ]);

    McpServer::actingAs($user)
        ->tool(GetRecipeTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('"markup"')
        ->assertSee('<div>Full</div>')
        ->assertSee('{% comment %}shared{% endcomment %}')
        ->assertSee('liquid')
        ->assertSee('3.1.0')
        ->assertSee(route('plugins.recipe', ['plugin' => $recipe->id]));
});

test('get recipe resolves markup from render_markup_view when inline markup is empty', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => null,
        'render_markup_view' => 'recipes.zen',
        'markup_language' => 'liquid',
    ]);

    McpServer::actingAs($user)
        ->tool(GetRecipeTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('recipes.zen')
        ->assertSee('markup')
        ->assertDontSee('"full":null');
});

test('get recipe returns data payload for the owner', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'data_strategy' => 'static',
        'data_payload' => ['temperature' => 72, 'unit' => 'F'],
    ]);

    McpServer::actingAs($user)
        ->tool(GetRecipeTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('"data_payload"')
        ->assertSee('temperature')
        ->assertSee('72');
});

test('get recipe returns an error for another users recipe', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $recipe = Plugin::factory()->for($otherUser)->create();

    McpServer::actingAs($user)
        ->tool(GetRecipeTool::class, ['id' => $recipe->id])
        ->assertHasErrors()
        ->assertSee('Recipe not found.');
});

test('get recipe returns an error for native plugins', function (): void {
    $user = User::factory()->create();
    $plugin = Plugin::factory()->for($user)->imageWebhook()->create();

    McpServer::actingAs($user)
        ->tool(GetRecipeTool::class, ['id' => $plugin->id])
        ->assertHasErrors()
        ->assertSee('Recipe not found.');
});

test('create recipe creates a recipe plugin for the user', function (): void {
    $user = User::factory()->create();

    McpServer::actingAs($user)
        ->tool(CreateRecipeTool::class, ['name' => 'New Recipe'])
        ->assertOk()
        ->assertSee('New Recipe');

    expect(Plugin::query()->where('user_id', $user->id)->where('name', 'New Recipe')->exists())->toBeTrue();
});

test('create recipe returns id and browser url', function (): void {
    $user = User::factory()->create();

    $response = McpServer::actingAs($user)
        ->tool(CreateRecipeTool::class, ['name' => 'Redirect Recipe']);

    $response
        ->assertOk()
        ->assertSee('"id"')
        ->assertSee('"url"');

    $recipe = Plugin::query()->where('user_id', $user->id)->where('name', 'Redirect Recipe')->first();

    expect($recipe)->not->toBeNull();

    $response
        ->assertSee((string) $recipe->id)
        ->assertSee(route('plugins.recipe', ['plugin' => $recipe->id]));
});

test('create recipe can set data strategy and polling url', function (): void {
    $user = User::factory()->create();

    McpServer::actingAs($user)
        ->tool(CreateRecipeTool::class, [
            'name' => 'Polling Recipe',
            'data_strategy' => 'polling',
            'polling_url' => 'https://example.com/data.json',
        ])
        ->assertOk()
        ->assertSee('https://example.com/data.json');

    $recipe = Plugin::query()->where('user_id', $user->id)->where('name', 'Polling Recipe')->first();

    expect($recipe)->not->toBeNull()
        ->and($recipe->data_strategy)->toBe('polling')
        ->and($recipe->polling_url)->toBe('https://example.com/data.json');
});

test('create recipe requires polling url when strategy is polling', function (): void {
    $user = User::factory()->create();

    McpServer::actingAs($user)
        ->tool(CreateRecipeTool::class, [
            'name' => 'Invalid Polling Recipe',
            'data_strategy' => 'polling',
        ])
        ->assertHasErrors()
        ->assertSee('Polling URL is required');
});

test('create recipe defaults to blade markup language', function (): void {
    $user = User::factory()->create();

    McpServer::actingAs($user)
        ->tool(CreateRecipeTool::class, ['name' => 'Blade Recipe'])
        ->assertOk()
        ->assertSee('blade');

    $recipe = Plugin::query()->where('user_id', $user->id)->where('name', 'Blade Recipe')->first();

    expect($recipe)->not->toBeNull()
        ->and($recipe->markup_language)->toBe('blade');
});

test('create recipe can set liquid markup language', function (): void {
    $user = User::factory()->create();

    McpServer::actingAs($user)
        ->tool(CreateRecipeTool::class, [
            'name' => 'Liquid Recipe',
            'markup_language' => 'liquid',
        ])
        ->assertOk()
        ->assertSee('liquid');

    $recipe = Plugin::query()->where('user_id', $user->id)->where('name', 'Liquid Recipe')->first();

    expect($recipe)->not->toBeNull()
        ->and($recipe->markup_language)->toBe('liquid');
});

test('update recipe markup updates layout columns', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create();

    McpServer::actingAs($user)
        ->tool(UpdateRecipeMarkupTool::class, [
            'id' => $recipe->id,
            'markup' => [
                'full' => '<div>Updated</div>',
                'shared' => 'shared markup',
            ],
        ])
        ->assertOk()
        ->assertSee('full')
        ->assertSee('shared');

    $recipe->refresh();

    expect($recipe->render_markup)->toBe('<div>Updated</div>')
        ->and($recipe->render_markup_shared)->toBe('shared markup');
});

test('update recipe markup can set markup language', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create();

    McpServer::actingAs($user)
        ->tool(UpdateRecipeMarkupTool::class, [
            'id' => $recipe->id,
            'markup_language' => 'liquid',
            'markup' => [
                'full' => '{% comment %}liquid{% endcomment %}',
            ],
        ])
        ->assertOk()
        ->assertSee('liquid');

    $recipe->refresh();

    expect($recipe->markup_language)->toBe('liquid')
        ->and($recipe->render_markup)->toBe('{% comment %}liquid{% endcomment %}');
});

test('get recipe returns webhook url when data strategy is webhook', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'data_strategy' => 'webhook',
    ]);

    $expectedUrl = route('api.custom_plugins.webhook', ['plugin' => $recipe->uuid]);

    McpServer::actingAs($user)
        ->tool(GetRecipeTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('webhook')
        ->assertSee($expectedUrl);
});

test('update recipe settings can set polling url', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'data_strategy' => 'polling',
        'polling_url' => null,
    ]);

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'data_strategy' => 'polling',
            'polling_url' => 'https://example.com/data.json',
        ])
        ->assertOk()
        ->assertSee('https://example.com/data.json');

    $recipe->refresh();

    expect($recipe->data_strategy)->toBe('polling')
        ->and($recipe->polling_url)->toBe('https://example.com/data.json');
});

test('update recipe settings can switch to webhook and returns webhook url', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'data_strategy' => 'polling',
        'polling_url' => 'https://example.com/data.json',
    ]);

    $expectedUrl = route('api.custom_plugins.webhook', ['plugin' => $recipe->uuid]);

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'data_strategy' => 'webhook',
        ])
        ->assertOk()
        ->assertSee('webhook')
        ->assertSee($expectedUrl);

    $recipe->refresh();

    expect($recipe->data_strategy)->toBe('webhook');
});

test('update recipe settings updates render settings', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create();

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'markup_language' => 'liquid',
            'framework_version' => '3.1.0',
            'preferred_renderer' => 'trmnl-liquid',
        ])
        ->assertOk()
        ->assertSee('liquid')
        ->assertSee('3.1.0')
        ->assertSee('trmnl-liquid');

    $recipe->refresh();

    expect($recipe->markup_language)->toBe('liquid')
        ->and($recipe->framework_version)->toBe('3.1.0')
        ->and($recipe->preferred_renderer)->toBe('trmnl-liquid');
});

test('update recipe settings requires polling url when strategy is polling', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'data_strategy' => 'webhook',
        'polling_url' => null,
    ]);

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'data_strategy' => 'polling',
        ])
        ->assertHasErrors()
        ->assertSee('Polling URL is required');
});

test('update recipe settings rejects invalid framework versions', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create();

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'framework_version' => '1.0.0',
        ])
        ->assertHasErrors()
        ->assertSee('Framework version must be at least 2.0.0.');
});

function recipeWithConfigurationTemplate(User $user, array $configuration = []): Plugin
{
    return Plugin::factory()->for($user)->create([
        'configuration_template' => [
            'custom_fields' => [
                ['keyname' => 'api_key', 'field_type' => 'password', 'name' => 'API Key'],
                ['keyname' => 'units', 'field_type' => 'select', 'name' => 'Units', 'options' => ['Metric', 'Imperial']],
                ['keyname' => 'limit', 'field_type' => 'number', 'name' => 'Limit', 'optional' => true],
                ['keyname' => 'show_icons', 'field_type' => 'boolean', 'name' => 'Show icons'],
                [
                    'keyname' => 'source',
                    'field_type' => 'select',
                    'name' => 'Source',
                    'options' => [['Built-in' => 'builtin'], ['Custom' => 'custom']],
                    'default' => 'builtin',
                    'conditional_validation' => [['when' => 'custom', 'required' => 'custom_url']],
                ],
                ['keyname' => 'custom_url', 'field_type' => 'url', 'name' => 'Custom URL', 'optional' => true],
            ],
        ],
        'configuration' => $configuration,
    ]);
}

test('update recipe settings merges valid configuration values', function (): void {
    $user = User::factory()->create();
    $recipe = recipeWithConfigurationTemplate($user, ['api_key' => 'secret']);

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'configuration' => [['keyname' => 'units', 'value' => 'Imperial'], ['keyname' => 'limit', 'value' => '5'], ['keyname' => 'show_icons', 'value' => 'true']],
        ])
        ->assertOk()
        ->assertSee('"missing_required_configuration":[]', false);

    expect($recipe->refresh()->configuration)->toBe([
        'api_key' => 'secret',
        'units' => 'imperial',
        'limit' => 5,
        'show_icons' => true,
    ]);
});

test('update recipe settings rejects unknown keys and invalid options without saving', function (): void {
    $user = User::factory()->create();
    $recipe = recipeWithConfigurationTemplate($user, ['api_key' => 'secret', 'units' => 'metric']);

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'markup_language' => 'liquid',
            'configuration' => [['keyname' => 'units', 'value' => 'kelvin'], ['keyname' => 'colour', 'value' => 'red']],
        ])
        ->assertHasErrors()
        ->assertSee('units: Invalid option "kelvin". Allowed values: metric, imperial.')
        ->assertSee('colour: Unknown configuration field.')
        ->assertSee('Ask the user for these values');

    $recipe->refresh();

    expect($recipe->configuration)->toBe(['api_key' => 'secret', 'units' => 'metric'])
        ->and($recipe->markup_language)->not->toBe('liquid');
});

test('update recipe settings rejects configuration that leaves required fields empty', function (): void {
    $user = User::factory()->create();
    $recipe = recipeWithConfigurationTemplate($user);

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'configuration' => [['keyname' => 'api_key', 'value' => 'secret']],
        ])
        ->assertHasErrors()
        ->assertSee('units: Required.')
        ->assertSee('Ask the user for these values; do not invent them.');

    expect($recipe->refresh()->configuration)->toBe([]);
});

test('update recipe settings enforces conditionally required configuration fields', function (): void {
    $user = User::factory()->create();
    $recipe = recipeWithConfigurationTemplate($user, ['api_key' => 'secret', 'units' => 'metric']);

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'configuration' => [['keyname' => 'source', 'value' => 'Custom']],
        ])
        ->assertHasErrors()
        ->assertSee('custom_url: Required.');

    McpServer::actingAs($user)
        ->tool(UpdateRecipeSettingsTool::class, [
            'id' => $recipe->id,
            'configuration' => [['keyname' => 'source', 'value' => 'custom'], ['keyname' => 'custom_url', 'value' => 'https://example.com/feed']],
        ])
        ->assertOk();

    expect($recipe->refresh()->configuration)->toMatchArray([
        'source' => 'custom',
        'custom_url' => 'https://example.com/feed',
    ]);
});

test('update recipe settings exposes configuration as keyname and value entries to the assistant', function (): void {
    $schema = (new ObjectSchema((new UpdateRecipeSettingsTool)->schema(new JsonSchemaTypeFactory)))->toSchema();

    expect($schema['properties']['configuration']['type'])->toBe('array')
        ->and($schema['properties']['configuration']['items']['required'])->toBe(['keyname', 'value']);
});

test('get recipe reports missing required configuration and masks passwords', function (): void {
    $user = User::factory()->create();
    $recipe = recipeWithConfigurationTemplate($user, ['api_key' => 'super-secret']);

    McpServer::actingAs($user)
        ->tool(GetRecipeTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('"missing_required_configuration":["units"]', false)
        ->assertSee('********')
        ->assertDontSee('super-secret');
});

test('render recipe returns ok when markup renders', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => '<div>Hello</div>',
        'markup_language' => 'blade',
    ]);

    McpServer::actingAs($user)
        ->tool(RenderRecipeTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('"ok":true')
        ->assertSee('<div>Hello</div>');
});

test('render recipe returns an error message when liquid markup is invalid', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => '{% if %}',
        'markup_language' => 'liquid',
    ]);

    McpServer::actingAs($user)
        ->tool(RenderRecipeTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('"ok":false')
        ->assertSee('error');
});

test('check recipe markup returns ok without html for valid liquid and blade markup', function (string $language, string $markup): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => $markup,
        'markup_language' => $language,
    ]);

    McpServer::actingAs($user)
        ->tool(CheckRecipeMarkupTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('"ok":true', false)
        ->assertSee('"size":"full"', false)
        ->assertDontSee('<div', false);
})->with([
    'liquid' => ['liquid', '<div>{{ data.title }}</div>'],
    'blade without execution' => ['blade', '<div>{{ throw new RuntimeException("should not run") }}</div>'],
]);

test('check recipe markup reports liquid syntax errors with line, layout, and excerpt', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup_shared' => "{% assign label = 'Hello' %}\n{% assign sub = 'World' %}",
        'render_markup' => "<div class=\"layout\">\n  {% if %}\n</div>",
        'markup_language' => 'liquid',
    ]);

    McpServer::actingAs($user)
        ->tool(CheckRecipeMarkupTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('"ok":false', false)
        ->assertSee('"layout":"full"', false)
        ->assertSee('"line":2', false)
        ->assertSee('{% if %}')
        ->assertDontSee('"html"', false);
});

test('check recipe markup reports blade parse and compiler errors and identifies shared column', function (): void {
    $user = User::factory()->create();
    $parseErrorRecipe = Plugin::factory()->for($user)->create([
        'render_markup_shared' => "@php(\$a = )\n<div>shared</div>",
        'render_markup' => '<div>Full</div>',
        'markup_language' => 'blade',
    ]);

    McpServer::actingAs($user)
        ->tool(CheckRecipeMarkupTool::class, ['id' => $parseErrorRecipe->id])
        ->assertOk()
        ->assertSee('"ok":false', false)
        ->assertSee('"layout":"shared"', false)
        ->assertSee('"line":1', false)
        ->assertSee('@php($a = )')
        ->assertDontSee('"html"', false);

    $compilerErrorRecipe = Plugin::factory()->for($user)->create([
        'render_markup' => '<x-missing-test-component />',
        'markup_language' => 'blade',
    ]);

    McpServer::actingAs($user)
        ->tool(CheckRecipeMarkupTool::class, ['id' => $compilerErrorRecipe->id])
        ->assertOk()
        ->assertSee('"ok":false', false)
        ->assertSee('missing-test-component')
        ->assertDontSee('"html"', false);
});

test('check recipe markup maps blade parse errors to source lines when components are used', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => "<x-trmnl::view>\n<x-trmnl::layout>\n<div>ok</div>\n</x-trmnl::layout>\n</x-trmnl::view>\n{{ \$broken( }}",
        'markup_language' => 'blade',
    ]);

    McpServer::actingAs($user)
        ->tool(CheckRecipeMarkupTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('"ok":false', false)
        ->assertSee('"layout":"full"', false)
        ->assertSee('"line":6', false)
        ->assertSee('> 6 | {{ $broken( }}', false);
});

test('check recipe markup fails blade markup when blade execution is disabled', function (): void {
    config(['app.blade.allow_php_execution' => false]);

    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => '<div>{{ $data["title"] ?? "" }}</div>',
        'markup_language' => 'blade',
    ]);

    McpServer::actingAs($user)
        ->tool(CheckRecipeMarkupTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('"ok":false', false)
        ->assertSee('Blade markup is disabled on this server');
});

test('patch recipe markup rejects an empty size layout that falls back to full', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => '<div>Full</div>',
        'render_markup_half_horizontal' => null,
        'markup_language' => 'liquid',
    ]);

    McpServer::actingAs($user)
        ->tool(PatchRecipeMarkupTool::class, [
            'id' => $recipe->id,
            'layout' => 'half_horizontal',
            'old' => 'Full',
            'new' => 'Half',
        ])
        ->assertHasErrors()
        ->assertSee('falls back to full');

    $recipe->refresh();

    expect($recipe->render_markup)->toBe('<div>Full</div>')
        ->and($recipe->render_markup_half_horizontal)->toBeNull();
});

test('patch recipe markup replaces a unique snippet, leaves other layouts alone, and returns syntax check', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => "<div class=\"layout\">\n  <span>21°C — {% if %}</span>\n</div>",
        'render_markup_quadrant' => '<div>Keep quadrant</div>',
        'markup_language' => 'liquid',
    ]);

    McpServer::actingAs($user)
        ->tool(PatchRecipeMarkupTool::class, [
            'id' => $recipe->id,
            'layout' => 'full',
            'old' => '{% if %}',
            'new' => '{% if true %}ok{% endif %}',
        ])
        ->assertOk()
        ->assertSee('"layout":"full"', false)
        ->assertSee('"check":{"ok":true,"size":"full"}', false);

    $recipe->refresh();

    expect($recipe->render_markup)->toBe("<div class=\"layout\">\n  <span>21°C — {% if true %}ok{% endif %}</span>\n</div>")
        ->and($recipe->render_markup_quadrant)->toBe('<div>Keep quadrant</div>');
});

test('patch recipe markup returns syntax error details when markup is still invalid after patching', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup_shared' => '{% assign title = "Demo" %}',
        'render_markup' => "<div>{{ title }}</div>\n{% if %}",
        'markup_language' => 'liquid',
    ]);

    McpServer::actingAs($user)
        ->tool(PatchRecipeMarkupTool::class, [
            'id' => $recipe->id,
            'layout' => 'shared',
            'old' => 'Demo',
            'new' => 'Updated',
        ])
        ->assertOk()
        ->assertSee('"ok":false', false)
        ->assertSee('"layout":"full"', false)
        ->assertSee('"line":2', false)
        ->assertSee('{% if %}');

    expect($recipe->refresh()->render_markup_shared)->toBe('{% assign title = "Updated" %}');
});

test('patch recipe markup can delete a snippet when new is empty', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => '<div>Keep</div><!-- remove -->',
        'markup_language' => 'liquid',
    ]);

    McpServer::actingAs($user)
        ->tool(PatchRecipeMarkupTool::class, [
            'id' => $recipe->id,
            'layout' => 'full',
            'old' => '<!-- remove -->',
            'new' => '',
        ])
        ->assertOk()
        ->assertSee('"ok":true', false);

    expect($recipe->refresh()->render_markup)->toBe('<div>Keep</div>');
});

test('patch recipe markup rejects missing or repeated snippets without modifying the recipe', function (string $old, string $expectedError): void {
    $user = User::factory()->create();
    $original = '<span>item</span><span>item</span>';
    $recipe = Plugin::factory()->for($user)->create([
        'render_markup' => $original,
        'markup_language' => 'liquid',
    ]);

    McpServer::actingAs($user)
        ->tool(PatchRecipeMarkupTool::class, [
            'id' => $recipe->id,
            'layout' => 'full',
            'old' => $old,
            'new' => '<span>changed</span>',
        ])
        ->assertHasErrors()
        ->assertSee($expectedError);

    expect($recipe->refresh()->render_markup)->toBe($original);
})->with([
    'missing snippet' => ['<span>missing</span>', 'Snippet not found'],
    'repeated snippet' => ['<span>item</span>', 'matched 2 times'],
]);

test('mcp endpoint rejects unauthenticated requests', function (): void {
    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2024-11-05',
            'capabilities' => new stdClass,
            'clientInfo' => [
                'name' => 'test',
                'version' => '1.0.0',
            ],
        ],
    ])->assertUnauthorized();
});

test('mcp endpoint returns not found when the mcp toggle is disabled', function (): void {
    Toggle::disable('mcp');

    $user = User::factory()->create();

    Sanctum::actingAs($user, ['mcp']);

    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2024-11-05',
            'capabilities' => new stdClass,
            'clientInfo' => [
                'name' => 'test',
                'version' => '1.0.0',
            ],
        ],
    ])->assertNotFound();
});

test('mcp endpoint rejects tokens without the mcp ability', function (): void {
    $user = User::factory()->create();

    Sanctum::actingAs($user, ['update-screen']);

    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2024-11-05',
            'capabilities' => new stdClass,
            'clientInfo' => [
                'name' => 'test',
                'version' => '1.0.0',
            ],
        ],
    ])->assertForbidden();
});

test('mcp endpoint accepts tokens with the mcp ability', function (): void {
    $user = User::factory()->create();

    Sanctum::actingAs($user, ['mcp']);

    $this->postJson('/mcp', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2024-11-05',
            'capabilities' => new stdClass,
            'clientInfo' => [
                'name' => 'test',
                'version' => '1.0.0',
            ],
        ],
    ])->assertOk();
});

test('delete recipe deletes the owners recipe', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for($user)->create(['name' => 'Old Recipe']);

    McpServer::actingAs($user)
        ->tool(DeleteRecipeTool::class, ['id' => $recipe->id])
        ->assertOk()
        ->assertSee('Old Recipe');

    $this->assertModelMissing($recipe);
});

test('delete recipe returns an error for another users recipe', function (): void {
    $user = User::factory()->create();
    $recipe = Plugin::factory()->for(User::factory())->create();

    McpServer::actingAs($user)
        ->tool(DeleteRecipeTool::class, ['id' => $recipe->id])
        ->assertHasErrors()
        ->assertSee('Recipe not found.');

    $this->assertModelExists($recipe);
});

test('delete recipe returns an error for native plugins', function (): void {
    $user = User::factory()->create();
    $plugin = Plugin::factory()->for($user)->imageWebhook()->create();

    McpServer::actingAs($user)
        ->tool(DeleteRecipeTool::class, ['id' => $plugin->id])
        ->assertHasErrors()
        ->assertSee('Recipe not found.');

    $this->assertModelExists($plugin);
});
