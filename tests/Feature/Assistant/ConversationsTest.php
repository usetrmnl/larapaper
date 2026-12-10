<?php

use App\Models\User;
use Database\Factories\ConversationFactory;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Livewire\Livewire;
use OffloadProject\Toggle\Facades\Toggle;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function (): void {
    Toggle::enable('ai-assistant');
});

it('mounts', function (): void {
    actingAs(User::factory()->create());

    Livewire::test('assistant.conversations')
        ->assertOk()
        ->assertSeeText('No conversations yet');
});

it('shows conversations', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->count(20)->create(['title' => 'Test Title']);
    actingAs($user);

    Livewire::test('assistant.conversations')
        ->assertOk()
        ->assertSeeText('Test Title')
        ->assertSeeHtml('wire:click="gotoPage(2, \'page\')"');
});

it('links to a new conversation', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->create();

    actingAs($user);

    Livewire::test('assistant.conversations')
        ->assertSeeHtml('href="'.route('assistant.create').'"');
});

it('displays conversation metadata', function (): void {
    $user = User::factory()->create();
    $conversation = ConversationFactory::new()->recycle($user)->create([
        'created_at' => now()->subDays(5),
        'updated_at' => now()->subHours(2),
    ]);

    actingAs($user);

    Livewire::test('assistant.conversations')
        ->assertOk()
        ->assertSeeText($conversation->title)
        ->assertSeeText('2 hours ago')
        ->assertDontSeeText('5 days ago');
});

it('shows conversations in descending order by updated_at', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->create([
        'title' => 'Old Conversation',
        'updated_at' => now()->subDays(10),
    ]);
    ConversationFactory::new()->recycle($user)->create([
        'title' => 'Recent Conversation',
        'updated_at' => now(),
    ]);

    actingAs($user);

    $response = Livewire::test('assistant.conversations');

    // Recent conversation should appear before old conversation
    $htmlContent = $response->html();
    $recentPosition = mb_strpos($htmlContent, 'Recent Conversation');
    $oldPosition = mb_strpos($htmlContent, 'Old Conversation');

    expect($recentPosition)->toBeLessThan($oldPosition);
});

it('paginates conversations with 10 per page', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->count(15)->create();
    actingAs($user);

    Livewire::test('assistant.conversations')
        ->assertOk()
        ->assertSeeHtml('wire:click="gotoPage(2, \'page\')"')
        ->assertDontSeeHtml('wire:click="gotoPage(3, \'page\')"');
});

it('shows empty state with create button when no conversations', function (): void {
    $user = User::factory()->create();
    actingAs($user);

    Livewire::test('assistant.conversations')
        ->assertOk()
        ->assertSeeText('No conversations yet')
        ->assertSeeText('Every conversation you start is kept here.')
        ->assertSeeText('New conversation')
        ->assertSeeHtml('href="'.route('assistant.create').'"');
});

it('shows all conversation action buttons', function (): void {
    $user = User::factory()->create();
    $conversation = ConversationFactory::new()->recycle($user)->create();
    actingAs($user);

    Livewire::test('assistant.conversations')
        ->assertOk()
        ->assertSeeHtml('href="'.route('assistant.show', $conversation->id).'"')
        ->assertSeeHtml('wire:navigate.hover');
});

it('renders the conversations page', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->create(['title' => 'Test Title']);

    actingAs($user);

    get(route('assistant.conversations'))
        ->assertOk()
        ->assertSeeLivewire('assistant.conversations')
        ->assertSeeText('Test Title');
});

it('only lists the conversations of the current user', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->create(['title' => 'Mine']);
    ConversationFactory::new()->create(['title' => 'Somebody else\'s']);

    actingAs($user);

    Livewire::test('assistant.conversations')
        ->assertSeeText('Mine')
        ->assertDontSeeText('Somebody else\'s');
});

it('finds conversations by a part of their title', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->create(['title' => 'Planning the garden']);
    ConversationFactory::new()->recycle($user)->create(['title' => 'Tax return questions']);
    actingAs($user);

    Livewire::test('assistant.conversations')
        ->set('search', 'garden')
        ->assertSeeText('Planning the garden')
        ->assertDontSeeText('Tax return questions');
});

it('says so when no title matches the search', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->create(['title' => 'Planning the garden']);
    actingAs($user);

    Livewire::test('assistant.conversations')
        ->set('search', 'spaceship')
        ->assertSeeText('No conversations found')
        ->assertDontSeeText('No conversations yet')
        ->assertDontSeeText('Planning the garden');
});

it('goes back to the first page when the search changes', function (): void {
    $user = User::factory()->create();
    ConversationFactory::new()->recycle($user)->count(11)->create(['title' => 'Planning the garden']);
    actingAs($user);

    Livewire::test('assistant.conversations')
        ->call('gotoPage', 2)
        ->set('search', 'garden')
        ->assertSet('paginators.page', 1);
});

it('does not search the conversations of other users', function (): void {
    ConversationFactory::new()->create(['title' => 'Planning the garden']);
    actingAs(User::factory()->create());

    Livewire::test('assistant.conversations')
        ->set('search', 'garden')
        ->assertDontSeeText('Planning the garden');
});

it('shows a delete button for each conversation', function (): void {
    $user = User::factory()->create();
    $conversation = ConversationFactory::new()->recycle($user)->create();
    actingAs($user);

    Livewire::test('assistant.conversations')
        ->assertSeeHtml("confirmDelete('{$conversation->id}')");
});

it('deletes a conversation and its messages', function (): void {
    $user = User::factory()->create();
    $conversation = ConversationFactory::new()->recycle($user)->withMessages(3)->create(['title' => 'Planning the garden']);
    actingAs($user);

    Livewire::test('assistant.conversations')
        ->call('confirmDelete', $conversation->id)
        ->assertSet('conversationToDelete', $conversation->id)
        ->call('deleteConversation')
        ->assertDispatched('conversation-updated')
        ->assertDontSeeText('Planning the garden');

    expect(Conversation::query()->whereKey($conversation->id)->exists())->toBeFalse()
        ->and(ConversationMessage::query()->where('conversation_id', $conversation->id)->exists())->toBeFalse();
});

it('does not delete the conversations of other users', function (): void {
    $conversation = ConversationFactory::new()->create();
    actingAs(User::factory()->create());

    Livewire::test('assistant.conversations')
        ->call('confirmDelete', $conversation->id)
        ->assertNotFound();

    expect(Conversation::query()->whereKey($conversation->id)->exists())->toBeTrue();
});

it('goes back a page when the last conversation on a page is deleted', function (): void {
    $user = User::factory()->create();
    $conversations = ConversationFactory::new()->recycle($user)->count(11)->create();
    actingAs($user);

    $oldest = $conversations->sortBy('updated_at')->first();

    Livewire::test('assistant.conversations')
        ->call('gotoPage', 2)
        ->call('confirmDelete', $oldest->id)
        ->call('deleteConversation')
        ->assertSet('paginators.page', 1);
});
