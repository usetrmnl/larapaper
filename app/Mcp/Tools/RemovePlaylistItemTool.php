<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesUserPlaylists;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description('Remove an item (a recipe or a mashup) from its playlist. The recipes themselves are kept. To pause an item instead, use update-playlist-item with is_active false.')]
#[IsDestructive]
#[IsIdempotent]
class RemovePlaylistItemTool extends Tool
{
    use ResolvesUserPlaylists;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id' => 'required|integer',
        ]);

        $item = $this->findUserPlaylistItemOrFail($request, $validated['id']);

        if ($item instanceof Response) {
            return $item;
        }

        $playlist = $item->playlist;
        $item->delete();

        return Response::json([
            'id' => $item->id,
            'removed' => true,
            'playlist' => $this->playlistPayload($playlist),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The playlist item ID.')->required(),
        ];
    }
}
