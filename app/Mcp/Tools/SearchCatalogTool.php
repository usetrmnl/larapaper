<?php

namespace App\Mcp\Tools;

use App\Services\RecipeCatalogService;
use Exception;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search the TRMNL recipe catalog and the OSS recipe catalog by term and/or category. Pass list_categories: true to get the known category names.')]
#[IsReadOnly]
class SearchCatalogTool extends Tool
{
    /**
     * Most results returned per catalog.
     */
    protected const int RESULT_LIMIT = 25;

    public function __construct(private RecipeCatalogService $recipeCatalogService) {}

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'source' => 'nullable|string|in:trmnl,oss,all',
            'query' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:100',
            'page' => 'nullable|integer|min:1',
            'list_categories' => 'nullable|boolean',
        ]);

        if ($validated['list_categories'] ?? false) {
            return Response::json(['categories' => $this->recipeCatalogService->categories()]);
        }

        $source = $validated['source'] ?? 'all';
        $query = $validated['query'] ?? null;
        $category = $validated['category'] ?? null;
        $page = $validated['page'] ?? 1;
        $result = [];

        if ($source !== 'oss') {
            try {
                $trmnl = $this->recipeCatalogService->searchTrmnl($query, $category, $page, self::RESULT_LIMIT);

                $result['trmnl'] = [
                    'recipes' => array_map(fn (array $recipe): array => $this->trmnlPayload($recipe), $trmnl['data']),
                    'next_page' => $trmnl['next_page'],
                ];
            } catch (Exception $exception) {
                $result['trmnl'] = ['error' => 'The TRMNL catalog could not be searched: '.$exception->getMessage()];
            }
        }

        if ($source !== 'trmnl') {
            $oss = array_chunk($this->recipeCatalogService->searchOss($query, $category), self::RESULT_LIMIT);

            $result['oss'] = [
                'recipes' => array_map(fn (array $recipe): array => $this->ossPayload($recipe), $oss[$page - 1] ?? []),
                'next_page' => isset($oss[$page]) ? $page + 1 : null,
                'notice' => 'OSS catalog recipes come from third parties and are not reviewed.',
            ];
        }

        return Response::json($result);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->string()->enum(['trmnl', 'oss', 'all'])->description('Catalog to search: trmnl, oss, or all (default).'),
            'query' => $schema->string()->description('Search term, e.g. "weather".'),
            'category' => $schema->string()->description('Category to filter by, e.g. "education". Use list_categories to see the options.'),
            'page' => $schema->integer()->description('Page to fetch; pass the next_page of an earlier result to continue.'),
            'list_categories' => $schema->boolean()->description('Return the category names used in the catalogs instead of recipes.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $recipe
     * @return array<string, mixed>
     */
    private function trmnlPayload(array $recipe): array
    {
        return [
            'source' => 'trmnl',
            'id' => (string) $recipe['id'],
            'name' => $recipe['name'],
            'description' => $this->plainText($recipe['author_bio']),
            'categories' => $recipe['categories'],
            'installs' => data_get($recipe, 'stats.installs'),
            'detail_url' => $recipe['detail_url'],
        ];
    }

    /**
     * @param  array<string, mixed>  $recipe
     * @return array<string, mixed>
     */
    private function ossPayload(array $recipe): array
    {
        return [
            'source' => 'oss',
            'id' => $recipe['id'],
            'name' => $recipe['name'],
            'description' => $this->plainText($recipe['description']),
            'categories' => $recipe['categories'],
            'author' => $recipe['github'] ?? $recipe['author'],
            'license' => $recipe['license'],
            'repo_url' => $recipe['repo_url'],
        ];
    }

    private function plainText(?string $html): ?string
    {
        if (blank($html)) {
            return null;
        }

        return Str::limit(mb_trim(html_entity_decode(strip_tags($html))), 200);
    }
}
