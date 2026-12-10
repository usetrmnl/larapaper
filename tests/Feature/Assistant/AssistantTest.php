<?php

use App\Ai\Agents\AssistantAgent;
use App\Ai\Tools\AssistantMcpTool;
use App\Mcp\Tools\AddPlaylistItemTool;
use App\Mcp\Tools\CheckRecipeMarkupTool;
use App\Mcp\Tools\CreatePlaylistTool;
use App\Mcp\Tools\CreateRecipeTool;
use App\Mcp\Tools\DeletePlaylistTool;
use App\Mcp\Tools\DeleteRecipeTool;
use App\Mcp\Tools\GetRecipeTool;
use App\Mcp\Tools\InstallCatalogRecipeTool;
use App\Mcp\Tools\ListPlaylistsTool;
use App\Mcp\Tools\ListRecipesTool;
use App\Mcp\Tools\PatchRecipeMarkupTool;
use App\Mcp\Tools\RemovePlaylistItemTool;
use App\Mcp\Tools\RenderRecipeTool;
use App\Mcp\Tools\SearchCatalogTool;
use App\Mcp\Tools\UpdatePlaylistItemTool;
use App\Mcp\Tools\UpdatePlaylistTool;
use App\Mcp\Tools\UpdateRecipeMarkupTool;
use App\Mcp\Tools\UpdateRecipeSettingsTool;
use App\Models\Plugin;
use App\Models\User;
use Database\Factories\ConversationFactory;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Tools\LoadSkill;
use Laravel\Ai\Tools\Request;
use OffloadProject\Toggle\Facades\Toggle;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

it('hides every assistant page while the lab feature is off', function (string $routeName, bool $needsConversation): void {
    Toggle::disable('ai-assistant');

    $user = User::factory()->create();
    $parameters = $needsConversation ? [ConversationFactory::new()->recycle($user)->create()] : [];

    actingAs($user);

    get(route($routeName, $parameters))->assertNotFound();
})->with([
    'index' => ['assistant.index', false],
    'conversations' => ['assistant.conversations', false],
    'create' => ['assistant.create', false],
    'show' => ['assistant.show', true],
]);

it('shows the assistant menu item only while the lab feature is on', function (bool $isActive): void {
    $isActive ? Toggle::enable('ai-assistant') : Toggle::disable('ai-assistant');

    actingAs(User::factory()->create());

    $response = get(route('dashboard'))->assertOk();

    $isActive
        ? $response->assertSee(route('assistant.index'))
        : $response->assertDontSee(route('assistant.index'));
})->with(['on' => true, 'off' => false]);

it('opens the last conversation from the assistant entry point', function (): void {
    Toggle::enable('ai-assistant');

    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->withMessages(1)->create();
    $latest = ConversationFactory::new()->recycle($user)->withMessages(1)->create();

    actingAs($user);

    get(route('assistant.index'))->assertRedirect(route('assistant.show', $latest));
});

it('starts a new conversation from the assistant entry point when there is none', function (): void {
    Toggle::enable('ai-assistant');

    actingAs(User::factory()->create());

    get(route('assistant.index'))->assertRedirect(route('assistant.create'));
});

it('prompts the configured model, or the provider default when none is set', function (?string $configuredModel, string $expectedModel): void {
    config([
        'ai.default' => 'openrouter',
        'ai.assistant_model' => $configuredModel,
        'ai.providers.openrouter.models.text.default' => 'provider/default-model',
    ]);
    AssistantAgent::fake(['Hi']);

    AssistantAgent::make()->prompt('Hello');

    AssistantAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->model === $expectedModel);
})->with([
    'AI_MODEL set' => ['provider/chosen-model', 'provider/chosen-model'],
    'AI_MODEL unset' => [null, 'provider/default-model'],
    'AI_MODEL empty' => ['', 'provider/default-model'],
]);

it('gives the agent every tool of the MCP server', function (): void {
    $tools = collect(AssistantAgent::make()->tools());

    expect($tools)->each->toBeInstanceOf(AssistantMcpTool::class)
        ->and($tools->map->name()->all())->toEqualCanonicalizing([
            'list-recipes-tool',
            'get-recipe-tool',
            'create-recipe-tool',
            'check-recipe-markup-tool',
            'patch-recipe-markup-tool',
            'update-recipe-markup-tool',
            'update-recipe-settings-tool',
            'render-recipe-tool',
            'search-catalog-tool',
            'install-catalog-recipe-tool',
            'delete-recipe-tool',
            'list-playlists-tool',
            'create-playlist-tool',
            'update-playlist-tool',
            'delete-playlist-tool',
            'add-playlist-item-tool',
            'update-playlist-item-tool',
            'remove-playlist-item-tool',
        ]);
});

it('asks for approval only before a tool that changes data', function (string $toolClass, bool $needsApproval): void {
    $tool = new AssistantMcpTool(app($toolClass));

    expect($tool->shouldRequestApproval(new Request) !== null)->toBe($needsApproval);
})->with([
    'list' => [ListRecipesTool::class, false],
    'get' => [GetRecipeTool::class, false],
    'check markup' => [CheckRecipeMarkupTool::class, false],
    'render' => [RenderRecipeTool::class, false],
    'create' => [CreateRecipeTool::class, true],
    'patch markup' => [PatchRecipeMarkupTool::class, true],
    'update markup' => [UpdateRecipeMarkupTool::class, true],
    'update settings' => [UpdateRecipeSettingsTool::class, true],
    'search catalog' => [SearchCatalogTool::class, false],
    'install catalog recipe' => [InstallCatalogRecipeTool::class, true],
    'delete' => [DeleteRecipeTool::class, true],
    'list playlists' => [ListPlaylistsTool::class, false],
    'create playlist' => [CreatePlaylistTool::class, true],
    'update playlist' => [UpdatePlaylistTool::class, true],
    'delete playlist' => [DeletePlaylistTool::class, true],
    'add playlist item' => [AddPlaylistItemTool::class, true],
    'update playlist item' => [UpdatePlaylistItemTool::class, true],
    'remove playlist item' => [RemovePlaylistItemTool::class, true],
]);

it('runs a recipe tool as the signed-in user', function (): void {
    $user = User::factory()->create();
    Plugin::factory()->for($user)->create(['name' => 'My Recipe', 'plugin_type' => 'recipe']);
    Plugin::factory()->for(User::factory())->create(['name' => 'Other Recipe', 'plugin_type' => 'recipe']);

    actingAs($user);

    $result = (new AssistantMcpTool(new ListRecipesTool))->handle(new Request);

    expect($result)->toContain('My Recipe')->not->toContain('Other Recipe');
});

it('gives the agent the framework v3 skill without tools it does not have', function (): void {
    $loadSkill = new LoadSkill([...AssistantAgent::make()->skills()]);

    $skill = $loadSkill->handle(new Request(['name' => 'trmnl-framework-v3']));

    expect($loadSkill->description())->toContain('trmnl-framework-v3')
        ->and($skill)->toContain('TRMNLCharts.watch', 'render-recipe-tool')
        ->not->toContain('show_merge_variables')
        ->not->toContain('write_markup')
        ->not->toContain('screenshot_markup')
        ->not->toContain('show_integration')
        ->not->toContain('Template Guide');
});
