<?php

use App\Console\Commands\ExampleRecipesSeederCommand;
use App\Models\Plugin;
use App\Plugins\PluginRegistry;
use App\Services\Plugin\Transform\TransformService;
use App\Services\PluginImportService;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;
use OffloadProject\Toggle\Facades\Toggle;

new class extends Component
{
    use WithFileUploads;

    public string $name;

    public int $data_stale_minutes = 60;

    public string $data_strategy = 'polling';

    public string $polling_url;

    public string $polling_verb = 'get';

    public $polling_header;

    public $polling_body;

    public $zipFile;

    public string $sortBy = 'date_asc';

    protected function nativePlugins(): array
    {
        $docs = [
            ['name' => 'Markup', 'flux_icon_name' => 'code-bracket', 'detail_view_url' => route('plugins.markup')],
            ['name' => Toggle::active('mcp') ? 'API & MCP' : 'API', 'flux_icon_name' => 'braces', 'detail_view_url' => route('plugins.api')],
        ];

        $registered = [];
        foreach (app(PluginRegistry::class)->all() as $handler) {
            if (! $handler->hasInstances()) {
                continue;
            }

            $registered[] = [
                'name' => $handler->name(),
                'flux_icon_name' => $handler->icon(),
                'detail_view_url' => route('plugins.type', ['type' => $handler->key()]),
            ];
        }

        return array_merge($docs, $registered);
    }

    protected $rules = [
        'name' => 'required|string|max:255',
        'data_stale_minutes' => 'required|integer|min:1',
        'data_strategy' => 'required|string|in:polling,webhook,static',
        'polling_url' => 'required_if:data_strategy,polling|nullable|url',
        'polling_verb' => 'required|string|in:get,post',
        'polling_header' => 'nullable|string|max:10240',
        'polling_body' => 'nullable|string',
    ];

    /**
     * Card data for the overview grid. Computed so it stays out of the Livewire snapshot.
     *
     * @return array<int, array{id?: int, name: string, icon_url?: ?string, flux_icon_name?: ?string, detail_view_url?: string, created_at?: ?string}>
     */
    #[Computed]
    public function plugins(): array
    {
        // Only show recipe plugins in the main list (image_webhook has its own management page)
        $userPlugins = auth()->user()?->plugins()
            ->where('plugin_type', 'recipe')
            ->get(['id', 'name', 'icon_url', 'flux_icon_name', 'created_at'])
            ->map(fn (Plugin $plugin): array => [
                'id' => $plugin->id,
                'name' => $plugin->name,
                'icon_url' => $plugin->icon_url,
                'flux_icon_name' => $plugin->flux_icon_name,
                'created_at' => $plugin->created_at?->toISOString(),
            ])
            ->all();

        return $this->sortPlugins(array_merge($this->nativePlugins(), $userPlugins ?? []));
    }

    public function refreshPlugins(): void
    {
        unset($this->plugins);
    }

    protected function sortPlugins(array $plugins): array
    {
        $pluginsToSort = array_values($plugins);

        switch ($this->sortBy) {
            case 'name_asc':
                usort($pluginsToSort, function ($a, $b) {
                    return strcasecmp($a['name'] ?? '', $b['name'] ?? '');
                });
                break;

            case 'name_desc':
                usort($pluginsToSort, function ($a, $b) {
                    return strcasecmp($b['name'] ?? '', $a['name'] ?? '');
                });
                break;

            case 'date_desc':
                usort($pluginsToSort, function ($a, $b) {
                    $aDate = $a['created_at'] ?? '1970-01-01';
                    $bDate = $b['created_at'] ?? '1970-01-01';

                    return strcmp($bDate, $aDate);
                });
                break;

            case 'date_asc':
                usort($pluginsToSort, function ($a, $b) {
                    $aDate = $a['created_at'] ?? '1970-01-01';
                    $bDate = $b['created_at'] ?? '1970-01-01';

                    return strcmp($aDate, $bDate);
                });
                break;
        }

        return $pluginsToSort;
    }

    public function updatedSortBy(): void
    {
        $this->refreshPlugins();
    }

    public function getListeners(): array
    {
        return [
            'plugin-installed' => 'refreshPlugins',
        ];
    }

    public function addPlugin(): void
    {
        abort_unless(auth()->user() !== null, 403);
        $this->validate();

        App\Models\Plugin::create([
            'uuid' => Str::uuid(),
            'user_id' => auth()->id(),
            'name' => $this->name,
            'data_stale_minutes' => $this->data_stale_minutes,
            'data_strategy' => $this->data_strategy,
            'polling_url' => $this->polling_url ?? null,
            'polling_verb' => $this->polling_verb,
            'polling_header' => $this->polling_header,
            'polling_body' => $this->polling_body,
        ]);

        $this->reset(['name', 'data_stale_minutes', 'data_strategy', 'polling_url', 'polling_verb', 'polling_header', 'polling_body']);
        $this->refreshPlugins();

        Flux::modal('add-plugin')->close();
    }

    public function seedExamplePlugins(): void
    {
        Artisan::call(ExampleRecipesSeederCommand::class, ['user_id' => auth()->id()]);
        $this->refreshPlugins();
    }

    public function transformIsEnabled(): bool
    {
        return TransformService::isEnabled();
    }

    public function importZip(PluginImportService $pluginImportService): void
    {
        abort_unless(auth()->user() !== null, 403);

        $this->validate([
            'zipFile' => 'required|file|mimes:zip|max:10240', // 10MB max
        ]);

        try {
            $plugin = $pluginImportService->importFromZip($this->zipFile, auth()->user());

            $this->refreshPlugins();
            $this->reset(['zipFile']);

            Flux::toast(variant: 'success', text: "\"{$plugin->name}\" installed successfully.");
        } catch (Exception $e) {
            Flux::toast(variant: 'danger', text: 'Error installing plugin: '.$e->getMessage());
        }
    }
};
?>

<div
    class="py-12"
    x-data="{
        searchTerm: '',
        showFilters: false,
        filterPlugins(plugins) {
            if (this.searchTerm.length <= 1) return plugins;
            const search = this.searchTerm.toLowerCase();
            return plugins.filter((p) => p.name.toLowerCase().includes(search));
        },
    }"
>
    <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
        <div class="mb-6 flex items-center justify-between">
            <h2 class="text-2xl font-semibold dark:text-gray-100">Plugins &amp; Recipes</h2>
            <div class="flex items-center space-x-2">
                <flux:button icon="funnel" variant="ghost" @click="showFilters = ! showFilters"></flux:button>
                <flux:dropdown>
                    <flux:button variant="primary" icon="plus" icon:trailing="chevron-down">Add …</flux:button>
                    <flux:menu>
                        <flux:modal.trigger name="add-plugin">
                            <flux:menu.item icon="plus">Add Recipe</flux:menu.item>
                        </flux:modal.trigger>
                        <flux:separator />
                        <flux:modal.trigger name="import-from-catalog">
                            <flux:menu.item icon="book-open">Import from OSS Catalog</flux:menu.item>
                        </flux:modal.trigger>
                        @if (config('services.trmnl.liquid_enabled'))
                            <flux:modal.trigger name="import-from-trmnl-catalog">
                                <flux:menu.item icon="book-open">Import from TRMNL Catalog</flux:menu.item>
                            </flux:modal.trigger>
                        @endif
                        <flux:separator />
                        <flux:modal.trigger name="import-zip">
                            <flux:menu.item icon="archive-box">Import Recipe Archive</flux:menu.item>
                        </flux:modal.trigger>
                        <flux:separator />
                        <flux:menu.item icon="beaker" wire:click="seedExamplePlugins">
                            Seed Example Recipes</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </div>
        </div>

        <div x-show="showFilters" class="mb-6 flex flex-col gap-4 sm:flex-row" style="display: none">
            <div class="flex-1">
                <flux:input
                    x-model="searchTerm"
                    placeholder="Search plugins by name (min. 2 characters)..."
                    icon="magnifying-glass"
                />
            </div>
            <div class="sm:w-64">
                <flux:select wire:model.live="sortBy">
                    <option value="date_asc">Oldest First</option>
                    <option value="date_desc">Newest First</option>
                    <option value="name_asc">Name (A-Z)</option>
                    <option value="name_desc">Name (Z-A)</option>
                </flux:select>
            </div>
        </div>

        <div x-show="searchTerm.length > 1" class="mb-4" style="display: none">
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                <span x-text="'Showing results for: ' + searchTerm"></span>
            </p>
        </div>

        <flux:modal name="import-zip" class="md:w-96">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg"
                        >Import Recipe
                        <flux:badge color="blue" class="ml-2">Beta</flux:badge>
                    </flux:heading>
                    <flux:subheading
                        >Upload a ZIP archive containing a TRMNL recipe — either exported from the cloud service or
                        structured using the
                        <a href="https://github.com/usetrmnl/trmnlp" target="_blank" class="underline">trmnlp</a>
                        project structure.</flux:subheading>
                </div>

                <div class="mb-4">
                    <flux:text
                        >The archive must at least contain <code>settings.yml</code> and
                        <code>full.liquid</code> files.</flux:text>
                    {{--                    <p>The ZIP file should contain the following structure:</p>--}}
                    {{--                    <pre class="mt-2 p-2 bg-gray-100 dark:bg-gray-800 rounded text-xs overflow-auto">--}}
                    {{--.--}}
                    {{--├── src--}}
                    {{--│   ├── full.liquid (required)--}}
                    {{--│   ├── settings.yml (required)--}}
                    {{--│   └── ...--}}
                    {{--└── ...--}}
                    {{--                    </pre>--}}
                </div>

                <div class="mb-4">
                    <flux:heading size="sm">Limitations</flux:heading>
                    <ul class="mt-2 list-disc pl-5">
                        <li><flux:text>Some Liquid filters may be not supported or behave differently</flux:text></li>
                        <li><flux:text>API responses in formats other than JSON are not yet supported</flux:text></li>
                        {{--                        <ul class="list-disc pl-5 mt-2">--}}
                        {{--                            <li><flux:text><code>date: "%N"</code> is unsupported. Use <code>date: "u"</code> instead </flux:text></li>--}}
                        {{--                        </ul>--}}
                    </ul>
                    <flux:text class="mt-1"
                        >Please report
                        <a href="https://github.com/usetrmnl/larapaper/issues/new" target="_blank" class="underline"
                            >issues on GitHub</a
                        >. Include your example zip file.</flux:text>
                    </li>
                </div>

                <form wire:submit="importZip">
                    <div class="mb-4">
                        <flux:label for="zipFile">.zip Archive</flux:label>
                        <input
                            type="file"
                            wire:model="zipFile"
                            id="zipFile"
                            accept=".zip"
                            class="block w-full cursor-pointer rounded-lg border border-gray-300 bg-gray-50 p-2.5 text-sm text-gray-900 focus:outline-none dark:border-gray-600 dark:bg-gray-700 dark:text-gray-400 dark:placeholder-gray-400"
                        />
                    </div>

                    <div class="flex">
                        <flux:spacer />
                        <flux:button type="submit" variant="primary">Import</flux:button>
                    </div>
                </form>
            </div>
        </flux:modal>

        <flux:modal name="import-from-catalog">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg"
                        >Import from Catalog
                        <flux:badge color="blue" class="ml-2">Beta</flux:badge>
                    </flux:heading>
                    <flux:subheading
                        >Browse and install Recipes from the community. Add yours
                        <a href="https://github.com/bnussbau/trmnl-recipe-catalog" class="underline" target="_blank"
                            >here</a
                        >.</flux:subheading>
                </div>
                <livewire:catalog.index />
            </div>
        </flux:modal>

        <flux:modal name="import-from-trmnl-catalog">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg"
                        >Import from TRMNL Recipe Catalog
                        <flux:badge color="yellow" class="ml-2">Alpha</flux:badge>
                    </flux:heading>
                    <flux:callout class="mt-4 mb-4" color="yellow">
                        <flux:heading size="sm">Limitations</flux:heading>
                        <ul class="mt-2 list-disc pl-5">
                            <li>
                                <flux:text>Requires <span class="font-mono">trmnl-liquid-cli</span> 0.3.0 or later.</flux:text>
                            </li>
                            <li>
                                <flux:text
                                    >API responses in formats other than <span class="font-mono">JSON</span> are not yet
                                    fully supported.</flux:text>
                            </li>
                            @unless ($this->transformIsEnabled())
                                <li>
                                    <flux:text>Transform/Serverless is not yet supported</flux:text>
                                </li>
                            @endunless
                            <li>
                                <flux:text>There are limitations in payload size (Data Payload, Template).</flux:text>
                            </li>
                        </ul>
                        <flux:text class="mt-1"
                            >Please report issues, aside from the known limitations, on
                            <a href="https://github.com/usetrmnl/larapaper/issues/new" target="_blank" class="underline"
                                >GitHub</a
                            >. Include the recipe URL.</flux:text>
                        </li>
                    </flux:callout>
                </div>
                <livewire:catalog.trmnl />
            </div>
        </flux:modal>

        <flux:modal name="add-plugin" class="md:w-96">
            <div class="space-y-6">
                <div>
                    <flux:heading size="lg">Add Recipe</flux:heading>
                </div>

                <form wire:submit="addPlugin">
                    <div class="mb-4">
                        <flux:input
                            label="Name"
                            wire:model="name"
                            id="name"
                            class="mt-1 block w-full"
                            type="text"
                            name="name"
                            autofocus
                        />
                    </div>

                    <div class="mb-4">
                        <flux:radio.group wire:model.live="data_strategy" label="Data Strategy" variant="segmented">
                            <flux:radio value="polling" label="Polling" />
                            <flux:radio value="webhook" label="Webhook" />
                            <flux:radio value="static" label="Static" />
                        </flux:radio.group>
                    </div>

                    @if ($data_strategy === 'polling')
                        <div class="mb-4">
                            <flux:input
                                label="Polling URL"
                                wire:model="polling_url"
                                id="polling_url"
                                placeholder="https://example.com/api"
                                class="mt-1 block w-full"
                                type="text"
                                name="polling_url"
                                autofocus
                            />
                        </div>

                        <div class="mb-4">
                            <flux:radio.group wire:model.live="polling_verb" label="Polling Verb" variant="segmented">
                                <flux:radio value="get" label="GET" />
                                <flux:radio value="post" label="POST" />
                            </flux:radio.group>
                        </div>

                        <div class="mb-4">
                            <flux:input
                                label="Polling Header"
                                wire:model="polling_header"
                                id="polling_header"
                                class="mt-1 block w-full"
                                type="text"
                                name="polling_header"
                                autofocus
                            />
                        </div>

                        @if ($polling_verb === 'post')
                            <div class="mb-4">
                                <flux:textarea
                                    label="Polling Body"
                                    wire:model="polling_body"
                                    id="polling_body"
                                    class="mt-1 block w-full font-mono"
                                    name="polling_body"
                                    rows="4"
                                    placeholder=""
                                />
                            </div>
                        @endif
                        <div class="mb-4">
                            <flux:input
                                label="Data is stale after minutes"
                                wire:model.live="data_stale_minutes"
                                id="data_stale_minutes"
                                class="mt-1 block w-full"
                                type="number"
                                name="data_stale_minutes"
                                autofocus
                            />
                        </div>
                    @endif

                    <div class="flex">
                        <flux:spacer />
                        <flux:button type="submit" variant="primary">Create Recipe</flux:button>
                    </div>
                </form>
            </div>
        </flux:modal>

        @php
            $allPlugins = $this->plugins;
        @endphp

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-6 md:grid-cols-3 lg:grid-cols-4">
            @foreach ($allPlugins as $index => $plugin)
                <div
                    wire:key="plugin-{{ $plugin['id'] ?? $plugin['name'] ?? $index }}"
                    x-data="{ pluginName: {{ json_encode(strtolower($plugin['name'] ?? '')) }} }"
                    x-show="searchTerm.length <= 1 || pluginName.includes(searchTerm.toLowerCase())"
                    class="h-full"
                >
                    <a
                        href="{{ $plugin['detail_view_url'] ?? route('plugins.recipe', ['plugin' => $plugin['id']]) }}"
                        class="group block h-full"
                        aria-label="{{ $plugin['name'] }}"
                    >
                        <flux:card
                            size="sm"
                            class="h-full transition-colors group-hover:bg-zinc-50 dark:group-hover:bg-zinc-800/60"
                        >
                            <div class="flex items-center gap-4">
                                <div
                                    class="flex size-10 shrink-0 items-center justify-center rounded-md bg-zinc-100 dark:bg-zinc-800/80"
                                    aria-hidden="true"
                                >
                                    @isset($plugin['icon_url'])
                                        <img
                                            src="{{ $plugin['icon_url'] }}"
                                            alt=""
                                            width="24"
                                            height="24"
                                            class="size-6 object-contain"
                                            loading="lazy"
                                            decoding="async"
                                        />
                                    @else
                                        <flux:icon
                                            name="{{ $plugin['flux_icon_name'] ?? 'puzzle-piece' }}"
                                            class="text-accent size-6"
                                        />
                                    @endif
                                </div>

                                <flux:heading class="min-w-0 flex-1 truncate">{{ $plugin['name'] }}</flux:heading>
                            </div>
                        </flux:card>
                    </a>
                </div>
            @endforeach
        </div>
    </div>
</div>
