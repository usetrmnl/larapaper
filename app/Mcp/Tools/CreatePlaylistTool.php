<?php

namespace App\Mcp\Tools;

use App\Http\Requests\Api\UpdatePlaylistRequest;
use App\Mcp\Concerns\ResolvesUserPlaylists;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Create a playlist on one of the authenticated user\'s devices, optionally limited to weekdays and a time window, with its own refresh time. Add recipes to it with add-playlist-item.')]
class CreatePlaylistTool extends Tool
{
    use ResolvesUserPlaylists;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'device_id' => 'required|integer',
            ...(new UpdatePlaylistRequest)->rules(),
            'name' => 'required|string|max:255',
        ]);

        $device = $this->findUserDeviceOrFail($request, $validated['device_id']);

        if ($device instanceof Response) {
            return $device;
        }

        $playlist = $device->playlists()->create([
            'name' => $validated['name'],
            'weekdays' => empty($validated['weekdays']) ? null : array_values(array_map(intval(...), $validated['weekdays'])),
            'active_from' => $validated['active_from'] ?? null,
            'active_until' => $validated['active_until'] ?? null,
            'refresh_time' => $validated['refresh_time'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return Response::json($this->playlistPayload($playlist->setRelation('device', $device)->refresh()));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'device_id' => $schema->integer()->description('The device ID from list-playlists.')->required(),
            'name' => $schema->string()->description('The playlist name.')->required(),
            ...self::playlistSettingsSchema($schema),
        ];
    }

    /**
     * Schema for the playlist settings shared by create-playlist and update-playlist.
     *
     * @return array<string, \Illuminate\JsonSchema\Types\Type>
     */
    public static function playlistSettingsSchema(JsonSchema $schema): array
    {
        return [
            'is_active' => $schema->boolean()->description('Whether the playlist is enabled.'),
            'weekdays' => $schema->array()->items($schema->integer())->description('Days the playlist is active: 0 = Sunday … 6 = Saturday. Empty list or null = every day.'),
            'active_from' => $schema->string()->description('Start of the daily active window, HH:MM in the user\'s timezone. Null = no time limit.'),
            'active_until' => $schema->string()->description('End of the daily active window, HH:MM. May be earlier than active_from to span midnight. Null = no time limit.'),
            'refresh_time' => $schema->integer()->description('Seconds between screens while this playlist plays, at least 60. Null = the device default refresh interval.'),
        ];
    }
}
