<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Providers\JetstreamServiceProvider;
use Laravel\Jetstream\Jetstream;

mutates(JetstreamServiceProvider::class);

it('registers the viewer as a workspace role that may only read', function (): void {
    $role = Jetstream::findRole(WorkspaceRole::Viewer->value);

    expect($role)->not->toBeNull()
        ->and($role->key)->toBe('viewer')
        ->and($role->permissions)->toBe(['read']);
});
