<?php

namespace App\Actions;

use App\Models\Playlist;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SortPlaylist
{
    public function handle(int $playlistId, int $position, User $user): void
    {
        $playlist = Playlist::query()->with('device')->findOrFail($playlistId);

        abort_unless($user->devices->contains($playlist->device), 403);

        DB::transaction(function () use ($playlist, $position): void {
            $ids = $playlist->device->playlists()
                ->orderBy('order')
                ->orderBy('id')
                ->pluck('id')
                ->all();

            $ids = array_values(array_diff($ids, [$playlist->id]));
            $position = max(0, min($position, count($ids)));
            array_splice($ids, $position, 0, [$playlist->id]);

            foreach ($ids as $index => $id) {
                Playlist::query()->whereKey($id)->update(['order' => $index]);
            }
        });
    }
}
