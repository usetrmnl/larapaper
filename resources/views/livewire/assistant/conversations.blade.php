<?php

use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Laravel\Ai\Models\Conversation;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/*
 * Adapted from kauffinger/livewire-chat-kit (MIT License, Copyright 2025 Konstantin Auffinger).
 */
new class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public ?string $conversationToDelete = null;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function confirmDelete(string $conversationId): void
    {
        $this->conversationToDelete = $this->findConversation($conversationId)->id;

        Flux::modal('delete-conversation')->show();
    }

    public function deleteConversation(): void
    {
        $conversation = $this->findConversation((string) $this->conversationToDelete);

        DB::transaction(function () use ($conversation): void {
            $conversation->messages()->delete();
            $conversation->delete();
        });

        $this->conversationToDelete = null;

        $lastPage = max(1, (int) ceil($this->conversationsQuery()->count() / 10));

        if ($this->getPage() > $lastPage) {
            $this->setPage($lastPage);
        }

        Flux::modal('delete-conversation')->close();
        Flux::toast(variant: 'success', text: __('Conversation deleted.'));

        $this->dispatch('conversation-updated');
    }

    public function render(): View
    {
        return $this->view([
            'conversations' => $this->conversationsQuery()
                ->latest('updated_at')
                ->paginate(10),
        ])
            ->layout('layouts::assistant')
            ->title(__('Conversations'));
    }

    /**
     * The current user's conversations, narrowed by the search.
     *
     * @return MorphMany<Conversation, \App\Models\User>
     */
    private function conversationsQuery(): MorphMany
    {
        return Auth::user()
            ->conversations()
            ->when($this->search !== '', fn (Builder $query) => $query->whereLike('title', "%{$this->search}%"));
    }

    private function findConversation(string $conversationId): Conversation
    {
        return Auth::user()->conversations()->findOrFail($conversationId);
    }
};
?>

<div class="mx-auto w-full max-w-3xl space-y-6 pb-6">
    <div class="flex min-h-10 items-center justify-between gap-4">
        <flux:heading size="xl" level="1">{{ __('Conversations') }}</flux:heading>

        <flux:button
            :href="route('assistant.create')"
            wire:navigate
            icon="plus"
            variant="primary"
            class="max-lg:hidden"
        >
            {{ __('New conversation') }}
        </flux:button>
    </div>

    <flux:input
        wire:model.live.debounce.250ms="search"
        type="search"
        icon="magnifying-glass"
        aria-label="{{ __('Search conversations') }}"
        placeholder="{{ __('Search by title') }}"
        x-init="matchMedia('(pointer: fine)').matches && $el.focus()"
    />

    @if ($conversations->isNotEmpty())
        <ul class="divide-y divide-zinc-200 dark:divide-white/10">
            @foreach ($conversations as $conversation)
                <li wire:key="conversation-{{ $conversation->id }}" class="flex items-center gap-2 py-1">
                    <a
                        href="{{ route('assistant.show', $conversation->id) }}"
                        wire:navigate.hover
                        class="flex min-w-0 flex-1 items-center gap-4 rounded-lg px-3 py-2.5 hover:bg-zinc-800/5 dark:hover:bg-white/[7%]"
                    >
                        <span class="min-w-0 flex-1 truncate font-medium text-zinc-800 dark:text-white">
                            {{ $conversation->title }}
                        </span>

                        <time
                            datetime="{{ $conversation->updated_at->toIso8601String() }}"
                            class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400"
                        >
                            {{ $conversation->updated_at->diffForHumans() }}
                        </time>
                    </a>

                    <flux:button
                        wire:click="confirmDelete('{{ $conversation->id }}')"
                        icon="trash"
                        size="sm"
                        variant="ghost"
                        aria-label="{{ __('Delete conversation') }}"
                    />
                </li>
            @endforeach
        </ul>

        {{ $conversations->links() }}

        <flux:modal name="delete-conversation" class="min-w-[22rem] space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete conversation?') }}</flux:heading>
                <flux:text class="mt-2">{{ __('This will permanently delete the conversation and all its messages.') }}</flux:text>
            </div>

            <div class="flex gap-2">
                <flux:spacer />
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button
                    wire:click="deleteConversation"
                    variant="danger"
                >{{ __('Delete conversation') }}</flux:button>
            </div>
        </flux:modal>
    @elseif ($search !== '')
        <div class="py-16 text-center">
            <flux:heading size="lg" level="2">{{ __('No conversations found') }}</flux:heading>
            <flux:text class="mt-1">{{ __('No title contains “:search”.', ['search' => $search]) }}</flux:text>

            <flux:button wire:click="$set('search', '')" class="mt-6">{{ __('Clear search') }}</flux:button>
        </div>
    @else
        <div class="py-16 text-center">
            <flux:heading size="lg" level="2">{{ __('No conversations yet') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Every conversation you start is kept here.') }}</flux:text>
        </div>
    @endif
</div>
