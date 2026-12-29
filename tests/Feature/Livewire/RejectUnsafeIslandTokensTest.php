<?php

use App\Models\User;
use Database\Factories\ConversationFactory;
use Illuminate\Testing\TestResponse;
use Livewire\ComponentHookRegistry;
use Livewire\Mechanisms\HandleComponents\Checksum;
use OffloadProject\Toggle\Facades\Toggle;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

// Livewire keeps its hooks in a static list. Left over from an earlier test, a hook that is registered too late would still run.
$forgetLivewireHooks = function (): void {
    (new ReflectionProperty(ComponentHookRegistry::class, 'componentHooks'))->setValue(null, []);
};

beforeAll($forgetLivewireHooks);
afterEach($forgetLivewireHooks);

beforeEach(function (): void {
    Toggle::enable('ai-assistant');

    $user = User::factory()->create();
    $conversation = ConversationFactory::new()->recycle($user)->withMessages()->create();

    actingAs($user);

    preg_match_all('/wire:snapshot="([^"]+)"/', get(route('assistant.show', $conversation))->assertOk()->getContent(), $matches);

    $this->snapshot = collect($matches[1])
        ->map(fn (string $snapshot): array => json_decode(html_entity_decode($snapshot, ENT_QUOTES), true))
        ->firstOrFail(fn (array $snapshot): bool => $snapshot['memo']['name'] === 'assistant.show');

    // Signs the page state with the install's key, as someone who knows that key can.
    $this->loadIsland = function (mixed $token): TestResponse {
        $snapshot = $this->snapshot;
        unset($snapshot['checksum']);
        $snapshot['memo']['islands'][0]['token'] = $token;
        $snapshot['checksum'] = Checksum::generate($snapshot);

        return postJson(app('livewire')->getUpdateUri(), [
            'components' => [[
                'snapshot' => json_encode($snapshot),
                'updates' => new stdClass,
                'calls' => [[
                    'method' => '__lazyLoadIsland',
                    'params' => [],
                    'metadata' => ['island' => ['name' => 'messages', 'mode' => 'morph']],
                ]],
            ]],
        ], ['X-Livewire' => 'true']);
    };
});

it('loads an island with the token from the page', function (): void {
    $token = $this->snapshot['memo']['islands'][0]['token'];

    $response = ($this->loadIsland)($token)->assertOk();

    expect($response->json('components.0.effects.islandFragments.0'))->toContain("name=messages|token={$token}");
});

it('refuses a signed island token that is not a hash and occurrence pair', function (mixed $token): void {
    ($this->loadIsland)($token)->assertNotFound();
})->with([
    'existing template outside the island directory' => '../../../../../resources/views/partials/head',
    'parent directory' => '../outside',
    'slash' => 'abcd1234/1',
    'empty' => '',
    'not a string' => [['abcd1234-1']],
]);
