<?php

use App\Ai\Agents\AssistantAgent;
use Flux\Flux;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Laravel\Ai\Approvals\Decision;
use Laravel\Ai\Approvals\Decisions;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Storage\StoredMessage;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/*
 * Adapted from kauffinger/livewire-chat-kit (MIT License, Copyright 2025 Konstantin Auffinger).
 */
new class extends Component
{
    #[Locked]
    public ?string $conversationId = null;

    #[Locked]
    public ?string $title = null;

    public string $newMessage = '';

    public string $pendingMessage = '';

    #[Locked]
    public int $messagesPerPage = 20;

    public function mount(?string $conversation = null): void
    {
        $conversation = $conversation === null ? null : Conversation::query()->findOrFail($conversation);

        abort_unless($conversation === null || $conversation->participant?->is(Auth::user()), 403);

        $this->conversationId = $conversation?->id;
        $this->title = $conversation?->title;
    }

    /**
     * @return CursorPaginator<int, StoredMessage>|null
     */
    #[Computed]
    public function history(): ?CursorPaginator
    {
        if ($this->conversationId === null) {
            return null;
        }

        return resolve(ConversationStore::class)
            ->paginateConversationMessages($this->conversationId, $this->messagesPerPage);
    }

    /**
     * @return list<array{id: string, role: string, content: string, reasoning: string, toolCalls: list<array<string, mixed>>, failed: bool}>
     */
    #[Computed]
    public function messages(): array
    {
        return collect($this->history?->items())
            ->reverse()
            ->map(fn (StoredMessage $message): array => [
                'id' => $message->id,
                'role' => $message->role,
                'content' => $message->content,
                'reasoning' => collect($message->steps)->pluck('reasoning')->filter()->implode("\n\n"),
                'toolCalls' => $message->toolCalls(),
                'failed' => $message->status === MessageStatus::Failed,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<PendingApproval>
     */
    #[Computed]
    public function pendingApprovals(): array
    {
        if ($this->conversationId === null) {
            return [];
        }

        return resolve(ConversationStore::class)->pendingApprovalsFor($this->conversationId);
    }

    /**
     * Get the name of the default AI provider when it lacks the API key it needs, or null when it is configured.
     */
    #[Computed]
    public function unconfiguredProvider(): ?string
    {
        $provider = (string) config('ai.default');
        $providerConfig = config("ai.providers.{$provider}");

        if (! is_array($providerConfig)) {
            return $provider;
        }

        // Ollama runs without a key, and Bedrock can use the default AWS credentials.
        if (in_array($providerConfig['driver'] ?? null, ['ollama', 'bedrock'], true)) {
            return null;
        }

        return blank($providerConfig['key'] ?? null) ? $provider : null;
    }

    public function showEarlierMessages(): void
    {
        $this->messagesPerPage += 20;
    }

    public function runAgent(): void
    {
        $message = mb_trim($this->pendingMessage);

        if ($message === '' || $this->pendingApprovals !== []) {
            $this->pendingMessage = '';

            return;
        }

        $this->streamAgent($message);
    }

    public function approveToolCalls(): void
    {
        if ($this->pendingApprovals === []) {
            return;
        }

        $this->streamAgent(Decision::approveAll());
    }

    public function rejectToolCalls(): void
    {
        if ($this->pendingApprovals === []) {
            return;
        }

        $this->streamAgent(Decision::rejectAll(__('The user declined this action.')));
    }

    public function render(): View
    {
        return $this->view()
            ->layout('layouts::assistant')
            ->title($this->title ?? __('New conversation'));
    }

    protected function streamAgent(Decisions|string $prompt): void
    {
        // An agent run with several steps and tool calls outlasts PHP's default time limit, which would kill the request before the conversation is stored.
        set_time_limit(0);

        $stream = AssistantAgent::make()
            ->continueOrStart($this->conversationId, as: Auth::user())
            ->stream($prompt);

        try {
            foreach ($stream as $event) {
                $this->stream(to: 'reply', content: $event->toArray());
            }
        } catch (\Throwable $exception) {
            report($exception);

            $this->newMessage = $this->pull('pendingMessage');

            Flux::toast(
                variant: 'danger',
                heading: __('The assistant could not respond.'),
                text: __('Please try again.'),
            );

            return;
        } finally {
            unset($this->history, $this->messages, $this->pendingApprovals);
            $this->renderIsland('messages');
        }

        // A new conversation keeps its pending message on screen until its own page takes over.
        if ($this->conversationId === null) {
            $this->redirectRoute('assistant.show', $stream->conversationId, navigate: true);

            return;
        }

        $this->pendingMessage = '';

        $this->dispatch('conversation-updated');
    }
};
?>

<div
    class="flex min-h-0 flex-1 flex-col gap-4 data-empty:justify-center data-empty:gap-8 data-empty:pb-[12dvh]"
    @if ($conversationId === null)
        data-empty
        x-bind:data-empty="$wire.pendingMessage === ''"
    @endif
>
    @if ($this->unconfiguredProvider !== null)
        <div wire:key="provider-warning" class="mx-auto w-full max-w-3xl shrink-0">
            <flux:callout variant="warning" icon="exclamation-triangle">
                <flux:callout.heading>{{ __('The AI provider is not configured') }}</flux:callout.heading>
                <flux:callout.text>
                    {{ __('The ":provider" provider has no API key. Add it to your .env file (for example OPENROUTER_API_KEY), or pick another provider with AI_PROVIDER.', ['provider' => $this->unconfiguredProvider]) }}
                </flux:callout.text>
            </flux:callout>
        </div>
    @endif

    @if ($conversationId === null)
        {{-- flux:heading leaves a Livewire block marker behind it. Outside this wrapper, the marker makes the morph re-insert the message input, which drops its focus. --}}
        <div wire:key="greeting" class="hidden in-data-empty:block">
            <flux:heading level="1" class="text-center text-3xl! font-medium! tracking-tight text-balance sm:text-4xl!">
                {{ __('What can I help you with?') }}
            </flux:heading>
        </div>
    @endif

    <div
        wire:key="conversation"
        class="relative flex min-h-0 flex-1 in-data-empty:hidden"
        x-data="{ isScrolledUp: false }"
    >
        <div
            class="-me-6 flex min-h-0 flex-1 [scrollbar-gutter:stable_both-edges] flex-col-reverse overflow-y-auto mask-t-from-[calc(100%-1.5rem)] pe-6 lg:-me-8 lg:pe-8"
            x-ref="messages"
            x-init="$el.scrollTop = $el.scrollHeight"
            x-on:scroll.passive="isScrolledUp = Math.abs($el.scrollTop) > 240"
        >
            <div class="mx-auto mb-auto flex w-full max-w-3xl flex-col gap-8 pt-6 pb-2">
                @island(name: 'messages')
                    @if ($this->history?->hasMorePages())
                        <div
                            wire:key="earlier-messages-{{ $messagesPerPage }}"
                            wire:intersect="showEarlierMessages"
                            class="flex justify-center"
                        >
                            <flux:icon.loading class="size-4 text-zinc-400" />
                        </div>
                    @endif

                    @foreach ($this->messages as $message)
                        <div wire:key="message-{{ $message['id'] }}">
                            @if ($message['role'] === 'user')
                                <x-chat.user-message :message="$message" />
                            @elseif ($message['role'] === 'assistant')
                                <x-chat.assistant-message :message="$message" />
                            @endif
                        </div>
                    @endforeach
                @endisland

                <div
                    wire:key="pending-user-message"
                    wire:show="pendingMessage !== ''"
                    class="motion-safe:animate-message-in"
                    style="display: none"
                >
                    <x-chat.user-message wire:text="pendingMessage" class="whitespace-pre-line" />
                </div>

                <div
                    wire:loading.block
                    wire:target="runAgent, approveToolCalls, rejectToolCalls"
                    wire:key="streaming-message"
                    class="hidden motion-safe:animate-message-in"
                >
                    <x-chat.assistant-message streaming />
                </div>
            </div>
        </div>

        <div
            class="pointer-events-none absolute inset-x-0 bottom-2 flex justify-center"
            style="display: none"
            x-show="isScrolledUp"
            x-transition.opacity
        >
            <flux:button
                size="sm"
                icon="arrow-down"
                class="pointer-events-auto rounded-full! shadow-md"
                :tooltip="__('Jump to the latest message')"
                aria-label="{{ __('Jump to the latest message') }}"
                x-on:click="$refs.messages.scrollTo({ top: 0, behavior: 'smooth' })"
            />
        </div>
    </div>

    @if ($this->pendingApprovals === [])
        @include('partials.assistant.message-input')
    @else
        <div
            wire:key="pending-approvals"
            wire:loading.remove
            wire:target="approveToolCalls, rejectToolCalls"
            class="mx-auto w-full max-w-3xl shrink-0 motion-safe:animate-message-in"
        >
            <x-chat.tool-approvals :approvals="$this->pendingApprovals" />
        </div>
    @endif

    @if ($conversationId === null)
        <div
            wire:key="suggestions"
            class="mx-auto hidden w-full max-w-3xl divide-y divide-zinc-200 px-2 in-data-empty:block dark:divide-white/10"
        >
            @foreach ([__('Add \'Weather\' to the default playlist'), __('Create a new recipe that retrieves the current temperature using Open-Meteo'), __('I want to know if it is Christmas already. Look for an existing recipe in the catalog.')] as $suggestion)
                <div class="py-1">
                    <flux:button
                        variant="ghost"
                        icon="arrow-up-right"
                        class="w-full justify-start! font-normal!"
                        x-on:click="
                            $wire.newMessage = {{ Js::from($suggestion) }};
                            $nextTick(() => $wire.$refs.input.focus())
                        "
                    >
                        {{ $suggestion }}
                    </flux:button>
                </div>
            @endforeach
        </div>
    @endif
</div>

@script
    <script>
        let cancelReply = () => {};

        $wire.$intercept('runAgent', ({ action }) => {
            cancelReply = () => action.cancel();
        });

        $js.send = () => {
            const send = () => {
                $wire.pendingMessage = $wire.newMessage.trim();
                $wire.newMessage = '';
                $wire.runAgent();
            };

            if ($wire.conversationId === null && document.startViewTransition) {
                document.startViewTransition(send);
            } else {
                send();
            }

            matchMedia('(pointer: fine)').matches && $wire.$refs.input.focus();
        };

        $js.stop = () => {
            cancelReply();

            $wire.newMessage = $wire.pendingMessage;
            $wire.pendingMessage = '';
            $wire.$refs.input.focus();
        };
    </script>
@endscript
