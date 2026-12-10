<?php

namespace App\Mcp\Tools;

use App\Http\Requests\Api\UpdatePlaylistRequest;
use App\Mcp\Concerns\ResolvesUserPlaylists;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Arr;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description('Update a playlist: rename it, enable or disable it, change its active weekdays and time window, or its refresh time. Only the fields you pass change; pass null to clear weekdays, active_from, active_until or refresh_time.')]
#[IsIdempotent]
class UpdatePlaylistTool extends Tool
{
    use ResolvesUserPlaylists;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'id' => 'required|integer',
            ...(new UpdatePlaylistRequest)->rules(),
        ]);

        $playlist = $this->findUserPlaylistOrFail($request, $validated['id']);

        if ($playlist instanceof Response) {
            return $playlist;
        }

        $updates = Arr::only($validated, ['name', 'is_active', 'weekdays', 'active_from', 'active_until', 'refresh_time']);

        if ($updates === []) {
            return Response::error('No playlist settings were provided to update.');
        }

        if (array_key_exists('weekdays', $updates)) {
            $updates['weekdays'] = empty($updates['weekdays']) ? null : array_values(array_map(intval(...), $updates['weekdays']));
        }

        $playlist->update($updates);

        return Response::json($this->playlistPayload($playlist->refresh()));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The playlist ID.')->required(),
            'name' => $schema->string()->description('The new playlist name.'),
            ...CreatePlaylistTool::playlistSettingsSchema($schema),
        ];
    }
}
