@props([
    'url',
    'aliasEnabled' => false,
])

<flux:field>
    <flux:label>Webhook URL</flux:label>
    <div class="mt-1 flex items-center gap-2">
        <flux:input :value="$url" class="block w-full font-mono" readonly copyable />
        <flux:modal.trigger name="rotate-webhook-url">
            <flux:tooltip content="Rotate webhook URL">
                <flux:button icon="arrow-path-rounded-square" variant="ghost" square aria-label="Rotate webhook URL" />
            </flux:tooltip>
        </flux:modal.trigger>
    </div>
    {{ $slot }}
</flux:field>

<flux:modal name="rotate-webhook-url" class="md:w-[28rem]">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">Rotate webhook URL?</flux:heading>
            <flux:subheading>Generate a new webhook URL for this plugin.</flux:subheading>
        </div>

        <flux:callout variant="danger" icon="exclamation-triangle">
            <flux:callout.heading>The current webhook URL stops working</flux:callout.heading>
            <flux:callout.text>
                Update the URL in every service that pushes data to this plugin.
                @if ($aliasEnabled)
                    The Alias URL changes too.
                @endif
            </flux:callout.text>
        </flux:callout>

        <div class="flex gap-2">
            <flux:spacer />
            <flux:modal.close>
                <flux:button variant="ghost">Cancel</flux:button>
            </flux:modal.close>
            <flux:button wire:click="rotateWebhookUrl" variant="danger">Rotate URL</flux:button>
        </div>
    </div>
</flux:modal>
