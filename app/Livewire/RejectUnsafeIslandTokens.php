<?php

namespace App\Livewire;

use Livewire\ComponentHook;

class RejectUnsafeIslandTokens extends ComponentHook
{
    /**
     * Livewire island tokens are "{8 hex chars}-{occurrence}". Anything else can
     * walk out of the island cache directory when Livewire builds a Blade path.
     *
     * @param  array<string, mixed>  $memo
     */
    public function hydrate(array $memo): void
    {
        foreach ($memo['islands'] ?? [] as $island) {
            if (! is_array($island)) {
                abort(404);
            }

            $token = $island['token'] ?? null;

            if (! is_string($token) || preg_match('/^[a-f0-9]{8}-[0-9]+$/', $token) !== 1) {
                abort(404);
            }
        }
    }
}
