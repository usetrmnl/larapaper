@props(['playlistId'])

<tr
    wire:key="playlist-empty-{{ $playlistId }}"
    wire:sort:ignore
    data-playlist-empty
    {{ $attributes->class('sorting:h-24 group-has-[[data-sort-item]]/playlist:hidden') }}
>
    <td colspan="4" class="p-0">
        <div class="sorting:hidden">
            <flux:callout variant="info">
                <flux:callout.heading>This playlist is empty</flux:callout.heading>
                <flux:callout.text>
                    Add recipes from
                    <flux:callout.link href="{{ route('plugins.index') }}" wire:navigate>
                        Plugins & Recipes</flux:callout.link
                    >.
                </flux:callout.text>
            </flux:callout>
        </div>
    </td>
</tr>
