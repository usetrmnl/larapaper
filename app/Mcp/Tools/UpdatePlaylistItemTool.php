<?php

namespace App\Mcp\Tools;

use App\Actions\SortPlaylistItem;
use App\Mcp\Concerns\ResolvesUserPlaylists;
use App\Models\PlaylistItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Update a playlist item: enable or disable it, move it to another position or to another playlist on the same device, or change its layout and recipes (turn a single recipe into a mashup or back).')]
class UpdatePlaylistItemTool extends Tool
{
    use ResolvesUserPlaylists;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id' => 'required|integer',
            'is_active' => 'nullable|boolean',
            'position' => 'nullable|integer|min:0',
            'playlist_id' => 'nullable|integer',
            'layout' => ['nullable', 'string', Rule::in($this->playlistItemLayouts())],
            'recipe_ids' => 'nullable|array|min:1',
            'recipe_ids.*' => 'integer',
        ]);

        $item = $this->findUserPlaylistItemOrFail($request, $validated['id']);

        if ($item instanceof Response) {
            return $item;
        }

        $hasLayoutChange = isset($validated['layout']) || isset($validated['recipe_ids']);
        $hasMove = isset($validated['position']) || isset($validated['playlist_id']);

        if (! $hasLayoutChange && ! $hasMove && ! isset($validated['is_active'])) {
            return Response::error('No playlist item changes were provided.');
        }

        $destination = $item->playlist;

        if (isset($validated['playlist_id']) && $validated['playlist_id'] !== $item->playlist_id) {
            $destination = $this->findUserPlaylistOrFail($request, $validated['playlist_id']);

            if ($destination instanceof Response) {
                return $destination;
            }

            if ($destination->device_id !== $item->playlist->device_id) {
                return Response::error('Items can only move between playlists of the same device.');
            }
        }

        if ($hasLayoutChange) {
            if (! $item->isMashup() && $item->plugin?->plugin_type !== 'recipe') {
                return Response::error('Only recipe items and mashups can change layout.');
            }

            $layout = $validated['layout'] ?? ($item->isMashup() ? $item->getMashupLayoutType() : 'full');
            $recipeIds = isset($validated['recipe_ids'])
                ? array_values(array_map(intval(...), $validated['recipe_ids']))
                : array_map(intval(...), $item->isMashup() ? $item->getMashupPluginIds() : [$item->plugin_id]);

            if (! isset($validated['recipe_ids'])) {
                $recipeIds = array_map(intval(...), PlaylistItem::takePluginIdsForLayout($layout, $recipeIds));
            }

            if ($error = $this->validateLayoutRecipes($request, $layout, $recipeIds)) {
                return $error;
            }

            $item->applyLayout($layout, $recipeIds);
        }

        if (isset($validated['is_active'])) {
            $item->update(['is_active' => (bool) $validated['is_active']]);
        }

        if ($hasMove) {
            $position = $validated['position'] ?? $destination->items()->whereKeyNot($item->id)->count();

            app(SortPlaylistItem::class)->handle($item->id, $position, $request->user(), $destination->id);
        }

        $item->refresh()->load('plugin');

        return Response::json([
            'item' => $this->playlistItemPayload($item),
            'playlist' => $this->playlistPayload($item->playlist),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The playlist item ID.')->required(),
            'is_active' => $schema->boolean()->description('Enable or disable the item without removing it.'),
            'position' => $schema->integer()->description('New 0-based position in the playlist. Defaults to the end when only playlist_id is given.'),
            'playlist_id' => $schema->integer()->description('Move the item to this playlist (same device only).'),
            'layout' => $schema->string()->enum($this->playlistItemLayouts())->description('New layout: full or a mashup layout. Without recipe_ids the current recipes are kept, so add recipe_ids when the layout needs more.'),
            'recipe_ids' => $schema->array()->items($schema->integer())->description('Recipe IDs for the layout, in slot order.'),
        ];
    }
}
