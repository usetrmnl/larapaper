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

#[Description('Permanently delete a playlist and all of its items. The recipes themselves are kept. Only use it when the user explicitly asks to delete a playlist.')]
#[IsDestructive]
#[IsIdempotent]
class DeletePlaylistTool extends Tool
{
    use ResolvesUserPlaylists;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id' => 'required|integer',
        ]);

        $playlist = $this->findUserPlaylistOrFail($request, $validated['id']);

        if ($playlist instanceof Response) {
            return $playlist;
        }

        $playlist->items()->delete();
        $playlist->delete();

        return Response::json([
            'id' => $playlist->id,
            'name' => $playlist->name,
            'deleted' => true,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The playlist ID.')->required(),
        ];
    }
}
