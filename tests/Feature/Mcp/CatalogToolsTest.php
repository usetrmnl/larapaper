<?php

use App\Mcp\Servers\McpServer;
use App\Mcp\Tools\InstallCatalogRecipeTool;
use App\Mcp\Tools\SearchCatalogTool;
use App\Models\Plugin;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use OffloadProject\Toggle\Facades\Toggle;
use Spatie\TemporaryDirectory\TemporaryDirectory;
use Symfony\Component\Yaml\Yaml;

beforeEach(function (): void {
    Toggle::enable('mcp');
    Cache::flush();
});

/**
 * @param  array<string, array<string, mixed>>  $recipes
 */
function fakeOssCatalog(array $recipes): void
{
    Http::fake([
        config('app.catalog_url') => Http::response(Yaml::dump($recipes, 6), 200),
    ]);
}

/**
 * @return array<string, mixed>
 */
function ossCatalogEntry(string $name, string $category, bool $compatible = true): array
{
    return [
        'name' => $name,
        'author' => ['github' => 'someone'],
        'author_bio' => ['description' => "{$name} description", 'category' => $category],
        'license' => 'MIT',
        'trmnlp' => ['zip_url' => 'https://example.com/'.Str::slug($name).'.zip', 'repo' => 'https://github.com/someone/repo'],
        'byos' => ['byos_laravel' => ['compatibility' => $compatible]],
    ];
}

/**
 * @return array<string, mixed>
 */
function trmnlCatalogEntry(int $id, string $name, ?string $category = null): array
{
    return [
        'id' => $id,
        'name' => $name,
        'icon_url' => "https://example.com/{$id}.png",
        'author_bio' => ['description' => "<p>{$name} bio</p>", 'category' => $category],
        'stats' => ['installs' => 5, 'forks' => 1],
    ];
}

function catalogRecipeZip(): string
{
    $temporaryDirectory = (new TemporaryDirectory)->deleteWhenDestroyed()->create();
    $path = $temporaryDirectory->path('recipe.zip');

    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::CREATE);
    $zip->addFromString('src/settings.yml', "name: Catalog Recipe\nrefresh_interval: 30\nstrategy: static\nstatic_data: '{}'\n");
    $zip->addFromString('src/full.liquid', '<div class="view view--full">Hello</div>');
    $zip->close();

    return file_get_contents($path);
}

test('search catalog finds compatible OSS recipes by term', function (): void {
    fakeOssCatalog([
        'weather' => ossCatalogEntry('Weather Station', 'environment'),
        'school' => ossCatalogEntry('School Timetable', 'education'),
        'old-weather' => ossCatalogEntry('Old Weather', 'environment', compatible: false),
    ]);

    McpServer::actingAs(User::factory()->create())
        ->tool(SearchCatalogTool::class, ['source' => 'oss', 'query' => 'weather'])
        ->assertOk()
        ->assertSee('Weather Station')
        ->assertDontSee('School Timetable')
        ->assertDontSee('Old Weather');
});

test('search catalog filters OSS recipes by category', function (): void {
    fakeOssCatalog([
        'weather' => ossCatalogEntry('Weather Station', 'environment'),
        'school' => ossCatalogEntry('School Timetable', 'Education, personal'),
    ]);

    McpServer::actingAs(User::factory()->create())
        ->tool(SearchCatalogTool::class, ['source' => 'oss', 'category' => 'education'])
        ->assertOk()
        ->assertSee('School Timetable')
        ->assertDontSee('Weather Station');
});

test('search catalog passes the term to the TRMNL search', function (): void {
    Http::fake([
        config('services.trmnl.base_url').'/recipes.json*' => Http::response([
            'data' => [trmnlCatalogEntry(42, 'Weather Circles', 'environment')],
            'next_page_url' => null,
        ]),
    ]);

    McpServer::actingAs(User::factory()->create())
        ->tool(SearchCatalogTool::class, ['source' => 'trmnl', 'query' => 'weather'])
        ->assertOk()
        ->assertSee('Weather Circles')
        ->assertSee('Weather Circles bio')
        ->assertDontSee('<p>', false);

    Http::assertSent(fn (Request $request): bool => $request['search'] === 'weather');
});

test('search catalog filters TRMNL recipes by category across pages', function (): void {
    Http::fake([
        config('services.trmnl.base_url').'/recipes.json?sort-by=popularity&page=1&per_page=100' => Http::response([
            'data' => [trmnlCatalogEntry(1, 'Sports Today', 'sports'), trmnlCatalogEntry(2, 'Daily Lesson', 'education')],
            'next_page_url' => '/recipes.json?page=2',
        ]),
        config('services.trmnl.base_url').'/recipes.json?sort-by=popularity&page=2&per_page=100' => Http::response([
            'data' => [trmnlCatalogEntry(3, 'Vocabulary', 'education,life')],
            'next_page_url' => null,
        ]),
    ]);

    McpServer::actingAs(User::factory()->create())
        ->tool(SearchCatalogTool::class, ['source' => 'trmnl', 'category' => 'education'])
        ->assertOk()
        ->assertSee('Daily Lesson')
        ->assertSee('Vocabulary')
        ->assertDontSee('Sports Today');
});

test('install catalog recipe installs a TRMNL recipe for the user', function (): void {
    $user = User::factory()->create();

    Http::fake([
        config('services.trmnl.base_url').'/recipes/42.json' => Http::response(['data' => trmnlCatalogEntry(42, 'Weather Circles')]),
        config('services.trmnl.base_url').'/api/plugin_settings/42/archive' => Http::response(catalogRecipeZip()),
    ]);

    $response = McpServer::actingAs($user)
        ->tool(InstallCatalogRecipeTool::class, ['source' => 'trmnl', 'id' => '42'])
        ->assertOk()
        ->assertSee('Catalog Recipe');

    $plugin = Plugin::query()->where('user_id', $user->id)->sole();

    $response->assertSee(route('plugins.recipe', ['plugin' => $plugin->id]));
    expect($plugin->icon_url)->toBe('https://example.com/42.png');
});

test('install catalog recipe installs an OSS recipe for the user', function (): void {
    $user = User::factory()->create();

    Http::fake([
        config('app.catalog_url') => Http::response(Yaml::dump(['school' => ossCatalogEntry('School Timetable', 'education')], 6)),
        'https://example.com/school-timetable.zip' => Http::response(catalogRecipeZip()),
    ]);

    McpServer::actingAs($user)
        ->tool(InstallCatalogRecipeTool::class, ['source' => 'oss', 'id' => 'school'])
        ->assertOk()
        ->assertSee('Catalog Recipe');

    expect(Plugin::query()->where('user_id', $user->id)->where('name', 'Catalog Recipe')->exists())->toBeTrue();
});

test('install catalog recipe returns an error for an unknown OSS recipe', function (): void {
    fakeOssCatalog(['school' => ossCatalogEntry('School Timetable', 'education')]);

    McpServer::actingAs(User::factory()->create())
        ->tool(InstallCatalogRecipeTool::class, ['source' => 'oss', 'id' => 'missing'])
        ->assertHasErrors(['Plugin not found']);

    expect(Plugin::query()->count())->toBe(0);
});
