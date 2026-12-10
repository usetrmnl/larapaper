<?php

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Laravel\Ai\Models\Conversation;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

/*
 * Adapted from kauffinger/livewire-chat-kit (MIT License, Copyright 2025 Konstantin Auffinger).
 */
new class extends Component
{
    /**
     * @return Collection<string, Collection<int, Conversation>>
     */
    #[Computed]
    public function conversationGroups(): Collection
    {
        $conversations = Auth::user()
            ->conversations()
            ->latest('updated_at')
            ->limit(30)
            ->get();

        return $conversations->groupBy(fn (Conversation $conversation): string => match (true) {
            $conversation->updated_at->isToday() => __('Today'),
            $conversation->updated_at->isYesterday() => __('Yesterday'),
            $conversation->updated_at->gte(today()->subDays(7)) => __('Previous 7 days'),
            default => __('Older'),
        });
    }

    #[On('conversation-updated')]
    public function refresh(): void
    {
        unset($this->conversationGroups);
    }
};
?>

<div class="flex min-h-0 flex-1 flex-col gap-4" x-on:livewire:navigated.document="$wire.refresh()">
    {{-- Livewire marks the current link in the browser. wire:ignore.self keeps a re-render of the sidebar from removing that mark. --}}
    <flux:sidebar.nav>
        <flux:sidebar.item
            icon="plus"
            :href="route('assistant.create')"
            wire:navigate
            wire:current.exact=""
            wire:ignore.self
        >
            {{ __('New conversation') }}
        </flux:sidebar.item>

        <flux:sidebar.item
            icon="magnifying-glass"
            :href="route('assistant.conversations')"
            wire:navigate.hover
            wire:current.exact=""
            wire:ignore.self
        >
            {{ __('Search conversations') }}
        </flux:sidebar.item>
    </flux:sidebar.nav>

    <div class="-mx-4 min-h-0 flex-1 overflow-y-auto px-4" wire:navigate:scroll>
        <flux:sidebar.nav class="gap-4">
            @foreach ($this->conversationGroups as $label => $conversations)
                <flux:sidebar.group :heading="$label" wire:key="group-{{ $label }}">
                    @foreach ($conversations as $conversation)
                        <flux:sidebar.item
                            :href="route('assistant.show', $conversation->id)"
                            wire:key="conversation-{{ $conversation->id }}"
                            wire:navigate.hover
                            wire:current.exact=""
                            wire:ignore.self
                        >
                            {{ $conversation->title }}
                        </flux:sidebar.item>
                    @endforeach
                </flux:sidebar.group>
            @endforeach
        </flux:sidebar.nav>
    </div>
</div>
