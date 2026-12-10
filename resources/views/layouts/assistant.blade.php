<x-layouts::app.header :title="$title ?? null">
    <flux:main class="flex h-[calc(100dvh-3.5rem-1px)] p-0!">
        <aside class="hidden w-72 shrink-0 flex-col border-e border-zinc-200 bg-zinc-50 p-4 lg:flex dark:border-zinc-700 dark:bg-zinc-900">
            @persist('assistant-sidebar-desktop')
                <livewire:assistant.sidebar :key="'desktop'" />
            @endpersist
        </aside>

        <div class="flex min-w-0 flex-1 flex-col overflow-y-auto p-6 lg:p-8">
            <div class="-mt-2 mb-4 flex shrink-0 items-center justify-between lg:hidden">
                <flux:modal.trigger name="assistant-conversations">
                    <flux:button
                        variant="subtle"
                        icon="bars-3-bottom-left"
                        inset="left"
                        aria-label="{{ __('Conversations') }}"
                    />
                </flux:modal.trigger>

                <flux:button
                    variant="subtle"
                    icon="plus"
                    inset="right"
                    :href="route('assistant.create')"
                    aria-label="{{ __('New conversation') }}"
                    wire:navigate
                />
            </div>

            {{ $slot }}
        </div>
    </flux:main>

    <flux:modal name="assistant-conversations" variant="flyout" position="left" class="flex w-72 flex-col lg:hidden">
        <livewire:assistant.sidebar :key="'mobile'" />
    </flux:modal>
</x-layouts::app.header>
