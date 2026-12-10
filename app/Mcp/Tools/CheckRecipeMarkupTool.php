<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesUserRecipes;
use App\Support\RecipeMarkupChecker;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Check syntax for a recipe layout without executing or rendering HTML. Returns ok: true on success, or the error message, layout column, line, and source excerpt on failure.')]
#[IsReadOnly]
class CheckRecipeMarkupTool extends Tool
{
    use ResolvesUserRecipes;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id' => 'required|integer',
            'size' => 'nullable|string|in:full,half_horizontal,half_vertical,quadrant',
        ]);

        $plugin = $this->findUserRecipeOrFail($request, $validated['id']);

        if ($plugin instanceof Response) {
            return $plugin;
        }

        $size = $validated['size'] ?? 'full';

        return Response::json(RecipeMarkupChecker::check($plugin, $size));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The recipe ID.')->required(),
            'size' => $schema->string()->description('Layout size to check: full (default), half_horizontal, half_vertical, or quadrant.'),
        ];
    }
}
