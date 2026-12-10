<?php

use App\Models\User;
use Database\Factories\ConversationFactory;
use Livewire\Livewire;
use OffloadProject\Toggle\Facades\Toggle;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

beforeEach(function (): void {
    Toggle::enable('ai-assistant');
});

it('mounts successfully', function (): void {
    actingAs(User::factory()->create());

    Livewire::test('assistant.sidebar')
        ->assertOk()
        ->assertSeeText('New conversation');
});

it('links to a new conversation', function (): void {
    actingAs(User::factory()->create());

    Livewire::test('assistant.sidebar')
        ->assertSeeHtml('href="'.route('assistant.create').'"');
});

it('displays user conversations', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->count(3)->create([
        'title' => 'My Chat',
    ]);

    actingAs($user);

    Livewire::test('assistant.sidebar')
        ->assertOk()
        ->assertSeeText('My Chat');
});

it('limits displayed conversations to the 30 most recent', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->count(3)->create([
        'title' => 'Old Conversation',
        'updated_at' => now()->subDays(10),
    ]);
    ConversationFactory::new()->recycle($user)->count(30)->create([
        'title' => 'Recent Conversation',
        'updated_at' => now(),
    ]);

    actingAs($user);

    Livewire::test('assistant.sidebar')
        ->assertOk()
        ->assertSeeText('Recent Conversation')
        ->assertDontSeeText('Old Conversation');
});

it('marks only the open conversation as current', function (): void {
    $user = User::factory()->create();
    [$open, $other] = ConversationFactory::new()->recycle($user)->count(2)->create();

    actingAs($user);

    $page = get(route('assistant.show', $open))->assertOk()->getContent();

    expect($page)
        ->toMatch('/<a[^>]*href="'.preg_quote(route('assistant.show', $open), '/').'"[^>]*data-current="/')
        ->not->toMatch('/<a[^>]*href="'.preg_quote(route('assistant.show', $other), '/').'"[^>]*data-current="/');
});

it('groups conversations by when they were last active', function (): void {
    $user = User::factory()->create();

    foreach (['Fresh' => now(), 'A day old' => now()->subDay(), 'A few days old' => now()->subDays(4), 'Ancient' => now()->subDays(40)] as $title => $updatedAt) {
        ConversationFactory::new()->recycle($user)->create(['title' => $title, 'updated_at' => $updatedAt]);
    }

    actingAs($user);

    Livewire::test('assistant.sidebar')->assertSeeTextInOrder([
        'Today', 'Fresh',
        'Yesterday', 'A day old',
        'Previous 7 days', 'A few days old',
        'Older', 'Ancient',
    ]);
});

it('links authenticated users to the conversation search', function (): void {
    actingAs(User::factory()->create());

    Livewire::test('assistant.sidebar')
        ->assertOk()
        ->assertSeeText('Search conversations')
        ->assertSeeHtml('href="'.route('assistant.conversations').'"');
});

it('keeps long conversation titles whole for the browser to truncate', function (): void {
    $user = User::factory()->create();
    $longTitle = 'This is a very long conversation title that should be truncated';
    ConversationFactory::new()->recycle($user)->create(['title' => $longTitle]);

    actingAs($user);

    Livewire::test('assistant.sidebar')
        ->assertOk()
        ->assertSeeText($longTitle);
});

it('refreshes its conversations when a conversation is updated', function (): void {
    $user = User::factory()->create();
    $conversation = ConversationFactory::new()->recycle($user)->create(['title' => 'New chat']);

    actingAs($user);

    $component = Livewire::test('assistant.sidebar')
        ->assertSeeText('New chat');

    $conversation->update(['title' => 'Unladen swallows']);

    $component
        ->dispatch('conversation-updated')
        ->assertSeeText('Unladen swallows')
        ->assertDontSeeText('New chat');
});

it('renders a unique key for every conversation', function (): void {
    $user = User::factory()->create();
    $conversations = ConversationFactory::new()->recycle($user)->count(2)->create();

    actingAs($user);

    Livewire::test('assistant.sidebar')
        ->assertSeeHtml('wire:key="conversation-'.$conversations[0]->id.'"')
        ->assertSeeHtml('wire:key="conversation-'.$conversations[1]->id.'"');
});

it('still refreshes after the conversation it was first rendered on is deleted', function (): void {
    $user = User::factory()->create();
    $conversation = ConversationFactory::new()->recycle($user)->create();
    actingAs($user);

    preg_match_all('/wire:snapshot="([^"]+)"/', get(route('assistant.show', $conversation))->getContent(), $matches);
    $sidebarSnapshot = collect($matches[1])
        ->map(fn (string $snapshot): string => html_entity_decode($snapshot, ENT_QUOTES))
        ->first(fn (string $snapshot): bool => str_contains($snapshot, 'assistant.sidebar'));

    $conversation->delete();

    postJson(app('livewire')->getUpdateUri(), [
        'components' => [[
            'snapshot' => $sidebarSnapshot,
            'updates' => new stdClass,
            'calls' => [['method' => 'refresh', 'params' => [], 'metadata' => new stdClass]],
        ]],
    ], ['X-Livewire' => 'true'])->assertOk();
});
