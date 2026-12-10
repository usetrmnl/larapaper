<?php

namespace App\Mcp\Concerns;

use App\Http\Resources\PlaylistItemResource;
use App\Http\Resources\PlaylistResource;
use App\Models\Device;
use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

trait ResolvesUserPlaylists
{
    /**
     * @return Builder<Playlist>
     */
    protected function userPlaylistsQuery(User $user): Builder
    {
        return Playlist::query()->whereHas('device', fn (Builder $query) => $query->where('user_id', $user->id));
    }

    protected function findUserDeviceOrFail(Request $request, int $id): Device|Response
    {
        return $request->user()->devices()->whereKey($id)->first()
            ?? Response::error('Device not found.');
    }

    protected function findUserPlaylistOrFail(Request $request, int $id): Playlist|Response
    {
        return $this->userPlaylistsQuery($request->user())->with('device')->whereKey($id)->first()
            ?? Response::error('Playlist not found.');
    }

    protected function findUserPlaylistItemOrFail(Request $request, int $id): PlaylistItem|Response
    {
        return PlaylistItem::query()
            ->with(['playlist.device', 'plugin'])
            ->whereHas('playlist.device', fn (Builder $query) => $query->where('user_id', $request->user()->getAuthIdentifier()))
            ->whereKey($id)
            ->first()
            ?? Response::error('Playlist item not found.');
    }

    /**
     * Valid layout keys for a playlist item: "full" for a single recipe, or a mashup layout.
     *
     * @return list<string>
     */
    protected function playlistItemLayouts(): array
    {
        return ['full', ...array_keys(PlaylistItem::getAvailableLayouts())];
    }

    /**
     * Check that the recipe count fits the layout and that every recipe belongs to the user.
     *
     * @param  list<int>  $recipeIds
     */
    protected function validateLayoutRecipes(Request $request, string $layout, array $recipeIds): ?Response
    {
        $required = PlaylistItem::getRequiredPluginCountForLayout($layout);

        if (count($recipeIds) !== $required) {
            return Response::error("Layout {$layout} needs exactly {$required} recipe_ids, got ".count($recipeIds).'.');
        }

        $ownedIds = $request->user()->plugins()
            ->where('plugin_type', 'recipe')
            ->whereIn('id', $recipeIds)
            ->pluck('id')
            ->all();

        $missingIds = array_values(array_diff($recipeIds, $ownedIds));

        if ($missingIds !== []) {
            return Response::error('Recipe not found: '.implode(', ', $missingIds).'. Use list-recipes to find recipe IDs.');
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function playlistPayload(Playlist $playlist, bool $withItems = true): array
    {
        $payload = [
            ...(new PlaylistResource($playlist))->resolve(),
            'device_name' => $playlist->device?->name,
            'url' => route('playlists.index'),
        ];

        if ($withItems) {
            $payload['items'] = $playlist->items()
                ->with('plugin')
                ->orderBy('order')
                ->orderBy('id')
                ->get()
                ->map(fn (PlaylistItem $item): array => $this->playlistItemPayload($item))
                ->all();
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    protected function playlistItemPayload(PlaylistItem $item): array
    {
        $payload = (new PlaylistItemResource($item))->resolve();

        if ($item->isMashup()) {
            $payload['mashup']['plugin_names'] = $item->mashupPluginNames();
        }

        return $payload;
    }
}
