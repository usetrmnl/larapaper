<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesUserPlaylists;
use App\Models\PlaylistItem;
use App\Models\Plugin;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Add a recipe, or a mashup of several recipes, to the end of a playlist. Use layout full with one recipe ID, or a mashup layout with exactly as many recipe IDs as the layout needs (list-playlists returns mashup_layouts with their counts).')]
class AddPlaylistItemTool extends Tool
{
    use ResolvesUserPlaylists;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'playlist_id' => 'required|integer',
            'recipe_ids' => 'required|array|min:1',
            'recipe_ids.*' => 'integer',
            'layout' => ['nullable', 'string', Rule::in($this->playlistItemLayouts())],
            'mashup_name' => 'nullable|string|max:255',
        ]);

        $playlist = $this->findUserPlaylistOrFail($request, $validated['playlist_id']);

        if ($playlist instanceof Response) {
            return $playlist;
        }

        $layout = $validated['layout'] ?? 'full';
        $recipeIds = array_values(array_map(intval(...), $validated['recipe_ids']));

        if ($error = $this->validateLayoutRecipes($request, $layout, $recipeIds)) {
            return $error;
        }

        $order = ($playlist->items()->max('order') ?? 0) + 1;

        if ($layout === 'full') {
            $item = $playlist->items()->create([
                'plugin_id' => $recipeIds[0],
                'is_active' => true,
                'order' => $order,
            ]);
        } else {
            $item = PlaylistItem::createMashup(
                $playlist,
                $layout,
                $recipeIds,
                $validated['mashup_name'] ?? Plugin::query()->findOrFail($recipeIds[0])->name.' Mashup',
                $order,
            );
        }

        return Response::json([
            'item' => $this->playlistItemPayload($item->refresh()->load('plugin')),
            'playlist' => $this->playlistPayload($playlist),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'playlist_id' => $schema->integer()->description('The playlist ID.')->required(),
            'recipe_ids' => $schema->array()->items($schema->integer())->description('Recipe IDs from list-recipes, in layout slot order. One for layout full.')->required(),
            'layout' => $schema->string()->enum($this->playlistItemLayouts())->description('full (default) for a single recipe, or a mashup layout: 1Lx1R, 1Tx1B (2 recipes), 1Lx2R, 2Lx1R, 2Tx1B, 1Tx2B (3 recipes), 2x2 (4 recipes).'),
            'mashup_name' => $schema->string()->description('Name for a mashup. Defaults to "<first recipe> Mashup".'),
        ];
    }
}
