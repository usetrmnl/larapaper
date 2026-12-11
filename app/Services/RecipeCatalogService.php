<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Plugin;
use App\Models\User;
use Exception;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Stevebauman\Purify\Facades\Purify;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads, searches and installs recipes from the TRMNL recipe catalog and the OSS recipe catalog.
 */
final class RecipeCatalogService
{
    /**
     * TRMNL catalog pages scanned per call when filtering by category, which the TRMNL API cannot do itself.
     */
    public const int TRMNL_CATEGORY_SCAN_PAGES = 5;

    /**
     * Largest page size the TRMNL recipes API accepts.
     */
    public const int TRMNL_MAX_PER_PAGE = 100;

    /**
     * Cache key of the mapped OSS catalog.
     */
    public const string OSS_CATALOG_CACHE_KEY = 'catalog_plugins';

    public function __construct(private PluginImportService $pluginImportService) {}

    /**
     * Get the OSS catalog recipes that are compatible with this version of LaraPaper, keyed by catalog id.
     *
     * @return array<string, array<string, mixed>>
     */
    public function ossRecipes(): array
    {
        return Cache::remember(self::OSS_CATALOG_CACHE_KEY, 43200, function (): array {
            try {
                $response = Http::timeout(10)->get(config('app.catalog_url'));
                $catalog = Yaml::parse($response->body());

                $currentVersion = config('app.version');

                return collect($catalog)
                    ->filter(function ($plugin) use ($currentVersion): bool {
                        if (! Arr::get($plugin, 'byos.byos_laravel.compatibility', false)) {
                            return false;
                        }

                        $minVersion = Arr::get($plugin, 'byos.byos_laravel.min_version');

                        return ! ($minVersion && $currentVersion && version_compare($currentVersion, $minVersion, '<'));
                    })
                    ->map(fn ($plugin, $key): array => [
                        'id' => $key,
                        'name' => Arr::get($plugin, 'name', 'Unknown Plugin'),
                        'description' => Purify::clean(Arr::get($plugin, 'author_bio.description')),
                        'author' => Arr::get($plugin, 'author.name', 'Unknown Author'),
                        'github' => Arr::get($plugin, 'author.github'),
                        'license' => Arr::get($plugin, 'license'),
                        'zip_url' => Arr::get($plugin, 'trmnlp.zip_url'),
                        'zip_entry_path' => Arr::get($plugin, 'trmnlp.zip_entry_path'),
                        'repo_url' => Arr::get($plugin, 'trmnlp.repo'),
                        'logo_url' => Arr::get($plugin, 'logo_url'),
                        'screenshot_url' => Arr::get($plugin, 'screenshot_url'),
                        'learn_more_url' => Arr::get($plugin, 'author_bio.learn_more_url'),
                        'preferred_renderer' => Arr::get($plugin, 'byos.byos_laravel.renderer'),
                        'categories' => $this->parseCategories(Arr::get($plugin, 'author_bio.category')),
                    ])
                    ->sortBy('name')
                    ->toArray();
            } catch (Exception $e) {
                Log::error('Failed to load catalog from URL: '.$e->getMessage());

                return [];
            }
        });
    }

    /**
     * Search the OSS catalog by a term (name, description or author) and/or a category.
     *
     * @return list<array<string, mixed>>
     */
    public function searchOss(?string $term = null, ?string $category = null): array
    {
        $term = mb_strtolower(mb_trim((string) $term));
        $category = mb_strtolower(mb_trim((string) $category));

        return collect($this->ossRecipes())
            ->filter(fn (array $recipe): bool => $category === '' || in_array($category, $recipe['categories'], true))
            ->filter(function (array $recipe) use ($term): bool {
                if ($term === '') {
                    return true;
                }

                $haystack = mb_strtolower(implode(' ', array_filter([
                    $recipe['name'],
                    strip_tags((string) $recipe['description']),
                    $recipe['author'],
                    $recipe['github'],
                ])));

                return str_contains($haystack, $term);
            })
            ->values()
            ->all();
    }

    /**
     * Fetch one page of the TRMNL recipe catalog, optionally narrowed by the TRMNL search.
     *
     * @return array{data: list<array<string, mixed>>, has_more: bool, total: int|null}
     */
    public function trmnlRecipes(?string $search = null, string $sort = 'newest', int $page = 1, ?int $perPage = null): array
    {
        $search = mb_trim((string) $search);
        $perPageKey = $perPage !== null ? '_per_'.$perPage : '';

        $query = array_filter([
            'search' => $search !== '' ? $search : null,
            'sort-by' => $sort,
            'page' => $page,
            'per_page' => $perPage,
        ], fn ($value): bool => $value !== null);

        $cacheKey = $search !== ''
            ? 'trmnl_recipes_search_'.md5($search).'_'.$sort.'_page_'.$page.$perPageKey
            : 'trmnl_recipes_'.$sort.'_page_'.$page.$perPageKey;

        $response = Cache::remember($cacheKey, $search !== '' ? 300 : 43200, function () use ($query): array {
            $response = Http::timeout(10)->get(config('services.trmnl.base_url').'/recipes.json', $query);

            if (! $response->successful()) {
                throw new RuntimeException('Failed to fetch TRMNL recipes');
            }

            return $response->json();
        });

        return [
            'data' => array_values(array_map(fn (array $item): array => $this->mapTrmnlRecipe($item), $response['data'] ?? [])),
            'has_more' => ! empty($response['next_page_url']),
            'total' => $response['total'] ?? null,
        ];
    }

    /**
     * Search the TRMNL catalog by a term and/or a category. A category filter scans several pages of the catalog
     * because the TRMNL API cannot filter by category; next_page tells where to continue.
     *
     * @return array{data: list<array<string, mixed>>, next_page: int|null}
     */
    public function searchTrmnl(?string $term = null, ?string $category = null, int $page = 1, int $limit = 25): array
    {
        $category = mb_strtolower(mb_trim((string) $category));

        if ($category === '') {
            $result = $this->trmnlRecipes($term, 'popularity', $page, $limit);

            return [
                'data' => $result['data'],
                'next_page' => $result['has_more'] ? $page + 1 : null,
            ];
        }

        $matches = [];
        $currentPage = $page;
        $lastPage = $page + self::TRMNL_CATEGORY_SCAN_PAGES - 1;

        while (true) {
            $result = $this->trmnlRecipes($term, 'popularity', $currentPage, self::TRMNL_MAX_PER_PAGE);

            foreach ($result['data'] as $recipe) {
                if (in_array($category, $recipe['categories'], true)) {
                    $matches[] = $recipe;
                }
            }

            if (! $result['has_more']) {
                return ['data' => array_slice($matches, 0, $limit), 'next_page' => null];
            }

            if (count($matches) >= $limit || $currentPage >= $lastPage) {
                return ['data' => array_slice($matches, 0, $limit), 'next_page' => $currentPage + 1];
            }

            ++$currentPage;
        }
    }

    /**
     * Fetch a single TRMNL recipe, or null when it cannot be found.
     *
     * @return array<string, mixed>|null
     */
    public function trmnlRecipe(string $id): ?array
    {
        try {
            $response = Http::timeout(10)->get(config('services.trmnl.base_url')."/recipes/{$id}.json");
        } catch (Exception $e) {
            Log::error('TRMNL catalog recipe fetch error: '.$e->getMessage());

            return null;
        }

        $item = $response->successful() ? ($response->json()['data'] ?? null) : null;

        return is_array($item) ? $this->mapTrmnlRecipe($item) : null;
    }

    /**
     * Get the categories used in both catalogs.
     *
     * @return list<string>
     */
    public function categories(): array
    {
        $categories = collect($this->ossRecipes())->pluck('categories')->flatten();

        try {
            $trmnlRecipes = $this->trmnlRecipes(null, 'popularity', 1, self::TRMNL_MAX_PER_PAGE)['data'];
            $categories = $categories->merge(collect($trmnlRecipes)->pluck('categories')->flatten());
        } catch (Exception $e) {
            Log::error('TRMNL catalog category fetch error: '.$e->getMessage());
        }

        return $categories->unique()->sort()->values()->all();
    }

    /**
     * Install a recipe from the OSS catalog for the user.
     *
     * @throws Exception When the recipe is unknown, has no download URL or cannot be imported
     */
    public function installOss(string $id, User $user): Plugin
    {
        $recipe = $this->ossRecipes()[$id] ?? null;

        if (! $recipe || ! $recipe['zip_url']) {
            throw new RuntimeException('Plugin not found or no download URL available.');
        }

        return $this->pluginImportService->importFromUrl(
            $recipe['zip_url'],
            $user,
            $recipe['zip_entry_path'] ?? null,
            config('services.trmnl.liquid_enabled') ? $recipe['preferred_renderer'] : null,
            $recipe['logo_url'] ?? null,
            allowDuplicate: true
        );
    }

    /**
     * Install a recipe from the TRMNL catalog for the user.
     *
     * @throws Exception When the recipe archive cannot be downloaded or imported
     */
    public function installTrmnl(string $id, User $user, ?string $iconUrl = null): Plugin
    {
        return $this->pluginImportService->importFromUrl(
            config('services.trmnl.base_url').'/api/plugin_settings/'.rawurlencode($id).'/archive',
            $user,
            null,
            config('services.trmnl.liquid_enabled') ? 'trmnl-liquid' : null,
            $iconUrl,
            allowDuplicate: true
        );
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public function mapTrmnlRecipe(array $item): array
    {
        return [
            'id' => $item['id'] ?? null,
            'name' => $item['name'] ?? 'Untitled',
            'icon_url' => $item['icon_url'] ?? null,
            'screenshot_url' => $item['screenshot_url'] ?? null,
            'author_bio' => Purify::clean(data_get($item, 'author_bio.description')),
            'stats' => [
                'installs' => data_get($item, 'stats.installs'),
                'forks' => data_get($item, 'stats.forks'),
            ],
            'detail_url' => isset($item['id'])
                ? config('services.trmnl.base_url').'/recipes/'.$item['id']
                : null,
            'categories' => $this->parseCategories(data_get($item, 'author_bio.category')),
        ];
    }

    /**
     * @return list<string>
     */
    private function parseCategories(mixed $categories): array
    {
        if (! is_string($categories)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (string $category): string => mb_strtolower(mb_trim($category)),
            explode(',', $categories),
        )));
    }
}
