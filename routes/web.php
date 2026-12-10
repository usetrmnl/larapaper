<?php

use App\Ai\Agents\AssistantAgent;
use App\Models\Plugin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {

    Route::livewire('/dashboard', 'device-dashboard')->name('dashboard');

    Route::livewire('/devices', 'devices.manage')->name('devices');
    Route::livewire('/devices/{device}/configure', 'devices.configure')->name('devices.configure');
    Route::livewire('/devices/{device}/logs', 'devices.logs')->name('devices.logs');

    Route::livewire('/device-models', 'device-models.index')->name('device-models.index');
    Route::livewire('/device-palettes', 'device-palettes.index')->name('device-palettes.index');

    Route::livewire('plugins', 'plugins.index')->name('plugins.index');

    Route::livewire('plugins/recipe/{plugin}', 'plugins.recipe')->name('plugins.recipe');
    Route::livewire('plugins/markup', 'plugins.markup')->name('plugins.markup');
    Route::livewire('plugins/api', 'plugins.api')->name('plugins.api');
    Route::livewire('plugins/type/{type}', 'plugins.type')->name('plugins.type');
    Route::livewire('plugins/type/{type}/{plugin}', 'plugins.type-instance')->name('plugins.type-instance');
    Route::livewire('playlists', 'playlists.index')->name('playlists.index');

    Route::middleware('toggle:ai-assistant')->prefix('assistant')->name('assistant.')->group(function () {
        Route::get('/', function (Request $request) {
            $conversationId = AssistantAgent::make()->continueLastConversation($request->user())->currentConversation();

            return $conversationId
                ? to_route('assistant.show', $conversationId)
                : to_route('assistant.create');
        })->name('index');

        Route::livewire('conversations', 'assistant.conversations')->name('conversations');
        Route::livewire('new', 'assistant.show')->name('create');
        Route::livewire('{conversation}', 'assistant.show')->name('show');
    });

    // trmnlp redirects to /account after login
    Route::redirect('/account', '/settings/api-tokens');

    Route::get('plugin_settings/{trmnlp_id}/edit', function (Request $request, string $trmnlp_id) {
        $plugin = Plugin::query()
            ->where('user_id', $request->user()->id)
            ->where('trmnlp_id', $trmnlp_id)->firstOrFail();

        return redirect()->route('plugins.recipe', ['plugin' => $plugin]);
    });
});

require __DIR__.'/auth.php';
require __DIR__.'/settings.php';
