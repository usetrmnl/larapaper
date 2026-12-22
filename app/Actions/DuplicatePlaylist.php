<?php

namespace App\Actions;

use App\Models\Playlist;
use App\Models\PlaylistItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DuplicatePlaylist
{
    /**
     * Copy a playlist with its schedule and items to the same device. The copy starts inactive, so the
     * device keeps showing the same screens until the copy is switched on.
     */
    public function handle(Playlist $playlist, User $user): Playlist
    {
        abort_unless($user->devices->contains($playlist->device), 403);

        return DB::transaction(function () use ($playlist): Playlist {
            $copy = $playlist->replicate();
            $copy->name = Str::limit($playlist->name, 248, '').' (copy)';
            $copy->is_active = false;
            $copy->save();

            $playlist->items()->orderBy('order')->orderBy('id')->get()
                ->each(function (PlaylistItem $item) use ($copy): void {
                    $itemCopy = $item->replicate(['last_displayed_at']);
                    $itemCopy->playlist_id = $copy->id;
                    $itemCopy->save();
                });

            return $copy;
        });
    }
}
