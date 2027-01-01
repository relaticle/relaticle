<?php

declare(strict_types=1);

use App\Http\Middleware\OpenWorkspace;
use App\Models\User;
use App\Support\CurrentWorkspace;

mutates(OpenWorkspace::class);

it('limits the users a workspace page can offer to its members once the page has opened', function (): void {
    $member = User::factory()->withWorkspace()->create();
    $outsiders = User::factory()->count(3)->create();

    expect(User::query()->count())->toBe(4);

    $this->actingAs($member)->get(route('app.tasks.index', $member->currentWorkspace))->assertOk();

    expect(User::query()->pluck('id')->all())->toBe([$member->getKey()])
        ->and(User::query()->whereKey($outsiders->modelKeys())->count())->toBe(0);
});

it('hands the crm workspace scope the workspace of the page', function (): void {
    $member = User::factory()->withWorkspace()->create();

    expect(resolve(CurrentWorkspace::class)->get())->toBeNull();

    $this->actingAs($member)->get(route('app.tasks.index', $member->currentWorkspace))->assertOk();

    expect(resolve(CurrentWorkspace::class)->get()?->is($member->currentWorkspace))->toBeTrue();
});
