<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesUserRecipes;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description('Permanently delete one of the authenticated user\'s recipes by ID. This cannot be undone. Only use it when the user explicitly asks to delete a recipe.')]
#[IsDestructive]
#[IsIdempotent]
class DeleteRecipeTool extends Tool
{
    use ResolvesUserRecipes;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id' => 'required|integer',
        ]);

        $plugin = $this->findUserRecipeOrFail($request, $validated['id']);

        if ($plugin instanceof Response) {
            return $plugin;
        }

        $plugin->delete();

        return Response::json([
            'id' => $plugin->id,
            'name' => $plugin->name,
            'deleted' => true,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The recipe ID.')->required(),
        ];
    }
}
