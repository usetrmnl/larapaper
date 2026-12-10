<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesUserRecipes;
use App\Models\User;
use App\Services\RecipeCatalogService;
use Exception;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Install a recipe from the TRMNL or OSS recipe catalog for the authenticated user. Use the source and id from search-catalog-tool. OSS catalog recipes come from third parties and are not reviewed.')]
class InstallCatalogRecipeTool extends Tool
{
    use ResolvesUserRecipes;

    public function __construct(private RecipeCatalogService $recipeCatalogService) {}

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'source' => 'required|string|in:trmnl,oss',
            'id' => 'required|string|max:255',
        ]);

        $user = $request->user();

        if (! $user instanceof User) {
            return Response::error('Unauthenticated.');
        }

        try {
            $plugin = $validated['source'] === 'oss'
                ? $this->recipeCatalogService->installOss($validated['id'], $user)
                : $this->recipeCatalogService->installTrmnl(
                    $validated['id'],
                    $user,
                    $this->recipeCatalogService->trmnlRecipe($validated['id'])['icon_url'] ?? null,
                );
        } catch (Exception $exception) {
            return Response::error('Error installing recipe: '.$exception->getMessage());
        }

        return Response::json([
            'id' => $plugin->id,
            'name' => $plugin->name,
            'url' => $this->recipeBrowserUrl($plugin),
            'markup_language' => $plugin->markup_language,
            'missing_required_configuration' => $this->recipeConfigurationPayload($plugin)['missing_required_configuration'] ?? [],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'source' => $schema->string()->enum(['trmnl', 'oss'])->description('Catalog the recipe comes from: trmnl or oss.')->required(),
            'id' => $schema->string()->description('Recipe id from search-catalog-tool.')->required(),
        ];
    }
}
