<?php

use Livewire\Component;

new class extends Component
{
    public $token;

    public $devices;

    public $selected_device;

    public function mount(): void
    {
        $token = Auth::user()?->tokens()?->first();
        if ($token === null) {
            $token = Auth::user()->createToken('api-token', ['update-screen']);
        }
        $this->token = $token->plainTextToken;

        $this->devices = auth()->user()->devices?->pluck('id', 'name');
        $this->selected_device = $this->devices->first();
    }

    public function regenerateToken()
    {
        Auth::user()->tokens()?->first()?->delete();
        $token = Auth::user()->createToken('api-token', ['update-screen']);
        $this->token = $token->plainTextToken;
    }
};
?>

<div class="py-12">
    <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
        <div class="mb-6 flex items-center justify-between">
            <h2 class="text-2xl font-semibold dark:text-gray-100">
                @toggle('mcp')
                    API &amp; MCP
                @elsetoggle
                    API
                @endtoggle
                <flux:badge size="sm" class="ml-2">Plugin</flux:badge>
            </h2>
        </div>

        <div class="mb-6 max-w-md">
            @if (isset($devices))
                <flux:select wire:model.live="selected_device" label="Select Device">
                    @foreach ($devices as $id => $name)
                        <flux:select.option value="{{ $name }}"> {{ $id }} </flux:select.option>
                    @endforeach
                </flux:select>
            @endif
        </div>

        <div>
            <p>
                <flux:badge>POST</flux:badge>
                <span class="ml-2 font-mono">{{ route('display.update') }}?device_id={{ $selected_device }}</span>
            </p>
            <div class="mt-4">
                <h3 class="text-lg">Headers</h3>
                <div>
                    Authorization <span class="ml-2 font-mono">Bearer {{ $token ?? '**********' }}</span>
                    <flux:button variant="subtle" size="xs" class="mt-2" wire:click="regenerateToken()">
                        Regenerate Token
                    </flux:button>
                </div>
            </div>

            <div class="mt-4">
                <h3 class="text-lg">Body</h3>
                <div class="font-mono">
                    <pre>
{&#x22;markup&#x22;:&#x22;&#x3C;h1&#x3E;Hello World&#x3C;/h1&#x3E;&#x22;}
                    </pre>
                </div>
            </div>
        </div>

        <div class="mt-6">
            <p>
                <flux:badge>GET</flux:badge><flux:badge>POST</flux:badge>
                <span class="ml-2 font-mono">{{ route('display.status') }}?device_id={{ $selected_device }}</span>
            </p>
            <div class="mt-4">
                <h3 class="text-lg">Headers</h3>
                <div>
                    Authorization <span class="ml-2 font-mono">Bearer {{ $token ?? '**********' }}</span>
                    <flux:button variant="subtle" size="xs" class="mt-2" wire:click="regenerateToken()">
                        Regenerate Token
                    </flux:button>
                </div>
            </div>
            <div class="mt-4">
                <h3 class="text-lg">Body <flux:badge size="sm">POST</flux:badge></h3>
                <div class="font-mono">
                    <pre>
{&#x22;default_refresh_interval&#x22;: 900, &#x22;sleep_mode_enabled&#x22;: true, &#x22;pause_until&#x22;: &#x22;2025-07-10T22:00:00+02:00&#x22;}
                    </pre>
                </div>
            </div>
        </div>

        <div class="mt-10 max-w-2xl">
            <h3 class="text-lg font-semibold dark:text-gray-100">TRMNL Companion app</h3>
            <flux:callout variant="secondary" icon="device-phone-mobile" class="mt-4">
                <flux:callout.text>
                    Push data from the
                    <a
                        href="https://help.trmnl.com/en/articles/12294875-trmnl-companion-for-ios"
                        target="_blank"
                        class="underline"
                    >TRMNL Companion App</a>
                    to webhook recipes.
                </flux:callout.text>
            </flux:callout>

            <div class="mt-4">
                <flux:field>
                    <flux:label>Companion API base URL</flux:label>
                    <flux:input :value="url('/api/companion')" class="font-mono" readonly copyable />
                </flux:field>
            </div>

            <div class="mt-4">
                <flux:label>Permanent API Key</flux:label>
                <div>
                    <span class="ml-2 font-mono">{{ $token ?? '**********' }}</span>
                    <flux:button variant="subtle" size="xs" class="mt-2" wire:click="regenerateToken()">
                        Regenerate Token
                    </flux:button>
                </div>
                <flux:text class="mt-2 text-zinc-500">
                    Alternatively, create a new
                    <a href="{{ route('settings.api-tokens') }}" wire:navigate class="underline">API Token</a> for just
                    the Companion app.
                </flux:text>
            </div>
        </div>

        @toggle('mcp')
            <div class="mt-10 max-w-2xl">
                <h3 class="text-lg font-semibold dark:text-gray-100">MCP</h3>
                <flux:callout variant="secondary" icon="cpu-chip" class="mt-4">
                    <flux:callout.text>
                        Connect AI clients such as Claude Code, Claude Desktop or Cursor to the
                        <a href="https://modelcontextprotocol.io" target="_blank" class="underline"
                            >Model Context Protocol</a>
                        server to list, create, update and render your recipes and manage playlists.
                    </flux:callout.text>
                </flux:callout>

                <div class="mt-4">
                    <flux:field>
                        <flux:label>MCP server URL</flux:label>
                        <flux:input :value="url('/mcp')" class="font-mono" readonly copyable />
                    </flux:field>
                </div>

                <div class="mt-4">
                    <flux:label>Token</flux:label>
                    <flux:text class="mt-2">
                        Create a new
                        <a href="{{ route('settings.api-tokens') }}" wire:navigate class="underline">API Token</a>
                        with token type <strong>MCP</strong>. Other tokens are not accepted by the MCP server.
                    </flux:text>
                </div>

                <div class="mt-4">
                    <flux:label>Claude Code</flux:label>
                    <div class="mt-2 overflow-x-auto font-mono text-sm">
                        <pre>
claude mcp add --transport http larapaper {{ url('/mcp') }} --header "Authorization: Bearer &lt;YOUR_MCP_TOKEN&gt;"</pre>
                    </div>
                </div>

                <div class="mt-4">
                    <flux:label>JSON configuration</flux:label>
                    <div class="mt-2 overflow-x-auto font-mono text-sm">
                        <pre>
{
  &#x22;mcpServers&#x22;: {
    &#x22;larapaper&#x22;: {
      &#x22;type&#x22;: &#x22;http&#x22;,
      &#x22;url&#x22;: &#x22;{{ url('/mcp') }}&#x22;,
      &#x22;headers&#x22;: {
        &#x22;Authorization&#x22;: &#x22;Bearer &lt;YOUR_MCP_TOKEN&gt;&#x22;
      }
    }
  }
}
                        </pre>
                    </div>
                </div>
            </div>
        @endtoggle
    </div>
</div>
