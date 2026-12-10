<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesUserRecipes;
use App\Support\RecipeMarkupChecker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Replace one exact snippet in a recipe layout (full, half_horizontal, half_vertical, quadrant, or shared) and run a syntax check on the result.')]
class PatchRecipeMarkupTool extends Tool
{
    use ResolvesUserRecipes;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id' => 'required|integer',
            'layout' => 'required|string|in:full,half_horizontal,half_vertical,quadrant,shared',
            'old' => 'present|string|min:1',
            'new' => 'present|nullable|string',
        ]);

        $plugin = $this->findUserRecipeOrFail($request, $validated['id']);

        if ($plugin instanceof Response) {
            return $plugin;
        }

        $layout = $validated['layout'];
        $column = self::RECIPE_LAYOUT_COLUMNS[$layout];
        $old = $validated['old'];
        $new = $validated['new'] ?? '';

        $current = $this->recipeMarkupLayouts($plugin)[$layout] ?? '';

        if ($current === '' && ! in_array($layout, ['full', 'shared'], true)) {
            return Response::error("The {$layout} layout is empty and falls back to full. Patch layout full instead, or create the {$layout} layout with update-recipe-markup. Nothing was changed.");
        }

        $matches = mb_substr_count($current, $old);

        if ($matches === 0) {
            return Response::error("Snippet not found in the {$layout} layout. Nothing was changed.");
        }

        if ($matches > 1) {
            return Response::error("Snippet matched {$matches} times in the {$layout} layout. Provide a longer snippet so it matches uniquely. Nothing was changed.");
        }

        $updated = str_replace($old, $new, $current);

        $plugin->update([
            $column => $updated !== '' ? $updated : null,
        ]);

        $size = $layout === 'shared' ? 'full' : $layout;

        return Response::json([
            'id' => $plugin->id,
            'url' => $this->recipeBrowserUrl($plugin),
            'layout' => $layout,
            'check' => RecipeMarkupChecker::check($plugin, $size),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The recipe ID.')->required(),
            'layout' => $schema->string()->description('Layout column to patch: full, half_horizontal, half_vertical, quadrant, or shared.')->required(),
            'old' => $schema->string()->description('Exact snippet to replace. Must occur once in the target layout.')->required(),
            'new' => $schema->string()->description('Replacement text. Pass an empty string to delete the snippet.')->required(),
        ];
    }
}
