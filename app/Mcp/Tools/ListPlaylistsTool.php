<?php

namespace App\Mcp\Tools;

use App\Mcp\Concerns\ResolvesUserPlaylists;
use App\Models\Device;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List the authenticated user\'s devices with their playlists and playlist items (single recipes and mashups). Use it to find device, playlist and item IDs before changing playlists.')]
#[IsReadOnly]
class ListPlaylistsTool extends Tool
{
    use ResolvesUserPlaylists;

    public function handle(Request $request): Response
    {
        $validated = $request->validate([
            'device_id' => 'nullable|integer',
        ]);

        $devices = $request->user()->devices()
            ->when(isset($validated['device_id']), fn ($query) => $query->whereKey($validated['device_id']))
            ->with(['playlists' => fn ($query) => $query->orderBy('created_at')->orderBy('id')])
            ->orderBy('id')
            ->get()
            ->map(fn (Device $device): array => [
                'id' => $device->id,
                'name' => $device->name,
                'default_refresh_interval' => $device->default_refresh_interval,
                'playlists' => $device->playlists
                    ->map(fn (Playlist $playlist): array => $this->playlistPayload($playlist->setRelation('device', $device)))
                    ->all(),
            ])
            ->all();

        return Response::json([
            'devices' => $devices,
            'mashup_layouts' => collect($this->playlistItemLayouts())
                ->mapWithKeys(fn (string $layout): array => [$layout => PlaylistItem::getRequiredPluginCountForLayout($layout)])
                ->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'device_id' => $schema->integer()->description('Only list playlists of this device.'),
        ];
    }
}
