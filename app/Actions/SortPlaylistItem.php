<?php

namespace App\Actions;

use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SortPlaylistItem
{
    public function handle(int $itemId, int $position, User $user, ?int $playlistId = null): void
    {
        $item = PlaylistItem::query()->with('playlist.device')->findOrFail($itemId);
        $sourcePlaylist = $item->playlist;

        abort_unless($user->devices->contains($sourcePlaylist->device), 403);

        $destinationPlaylistId = $playlistId ?? $sourcePlaylist->id;

        if ($destinationPlaylistId === $sourcePlaylist->id) {
            $this->reorderWithinPlaylist($item, $sourcePlaylist, $position);

            return;
        }

        $destinationPlaylist = Playlist::query()->with('device')->findOrFail($destinationPlaylistId);

        abort_unless($user->devices->contains($destinationPlaylist->device), 403);
        abort_unless($destinationPlaylist->device_id === $sourcePlaylist->device_id, 403);

        $this->moveToPlaylist($item, $sourcePlaylist, $destinationPlaylist, $position);
    }

    private function reorderWithinPlaylist(PlaylistItem $item, Playlist $playlist, int $position): void
    {
        $ids = $playlist->items()->orderBy('order')->orderBy('id')->pluck('id')->all();
        $currentIndex = array_search($item->id, $ids, true);

        if ($currentIndex === false) {
            return;
        }

        $ids = array_values(array_diff($ids, [$item->id]));
        $position = max(0, min($position, count($ids)));
        array_splice($ids, $position, 0, [$item->id]);

        $this->rewriteOrder($ids);
    }

    private function moveToPlaylist(PlaylistItem $item, Playlist $source, Playlist $destination, int $position): void
    {
        DB::transaction(function () use ($item, $source, $destination, $position): void {
            $destinationIds = $destination->items()->orderBy('order')->orderBy('id')->pluck('id')->all();
            $position = max(0, min($position, count($destinationIds)));
            array_splice($destinationIds, $position, 0, [$item->id]);

            $item->update(['playlist_id' => $destination->id]);

            $this->rewriteOrder($destinationIds);

            $sourceIds = $source->items()
                ->whereKeyNot($item->id)
                ->orderBy('order')
                ->orderBy('id')
                ->pluck('id')
                ->all();

            $this->rewriteOrder($sourceIds);
        });
    }

    /**
     * @param  list<int>  $ids
     */
    private function rewriteOrder(array $ids): void
    {
        foreach ($ids as $index => $itemId) {
            PlaylistItem::query()->whereKey($itemId)->update(['order' => $index]);
        }
    }
}
