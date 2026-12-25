<?php

declare(strict_types=1);

use App\Data\SequenceSettings;
use App\Enums\WorkspaceRole;
use App\Filament\Pages\EditWorkspace;
use App\Models\User;
use Filament\Facades\Filament;
use Relaticle\Sequences\Actions\SetPostalAddress;
use Relaticle\Sequences\Livewire\PostalAddress;

mutates(PostalAddress::class, SetPostalAddress::class);

beforeEach(function (): void {
    $this->owner = User::factory()->withWorkspace()->create();
    $this->workspace = $this->owner->currentWorkspace;
    $this->member = function (WorkspaceRole $role): User {
        $user = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
        $this->workspace->users()->attach($user, ['role' => $role->value]);

        return $user;
    };
    $this->as = function (User $user): void {
        $this->actingAs($user);
        Filament::setTenant($this->workspace);
    };
    $this->save = fn (?string $address) => livewire(PostalAddress::class, ['workspace' => $this->workspace])
        ->fillForm(['postal_address' => $address])->call('save');
});

it('lets owners and admins fill in, change and clear the address', function (string $who): void {
    ($this->as)($who === 'owner' ? $this->owner : ($this->member)(WorkspaceRole::Admin));
    livewire(EditWorkspace::class)->assertSeeLivewire(PostalAddress::class);

    ($this->save)("Acme Sales\n1 Harbour Street")->assertHasNoErrors()->assertNotified();
    expect($this->workspace->fresh()->sequence_settings->postalAddress)->toBe("Acme Sales\n1 Harbour Street");
    livewire(PostalAddress::class, ['workspace' => $this->workspace->fresh()])->assertFormSet(['postal_address' => "Acme Sales\n1 Harbour Street"]);

    ($this->save)(str_repeat('a', 256))->assertHasFormErrors(['postal_address' => 'max']);
    ($this->save)('  ')->assertHasNoErrors();
    expect($this->workspace->fresh()->sequence_settings->postalAddress)->toBeNull();
})->with(['owner', 'admin']);

it('refuses everyone else, and hides the field from them', function (string $who): void {
    $this->workspace->update(['sequence_settings' => new SequenceSettings('1 Harbour Street')]);
    $user = $who === 'no manager' ? ($this->member)(WorkspaceRole::Member) : User::factory()->withWorkspace()->create();
    ($this->as)($user);
    if ($who === 'no manager') {
        livewire(EditWorkspace::class)->assertDontSeeLivewire(PostalAddress::class);
    }

    ($this->save)('2 Other Street')->assertForbidden();
    expect($this->workspace->fresh()->sequence_settings->postalAddress)->toBe('1 Harbour Street');
})->with(['no manager', 'the owner of another workspace']);

it('offers the field only while the plan includes sequences', function (): void {
    withHostedBilling();
    ($this->as)($this->owner);
    livewire(EditWorkspace::class)->assertDontSeeLivewire(PostalAddress::class);

    ($this->save)('1 Harbour Street')->assertStatus(402);
    expect($this->workspace->fresh()->sequence_settings->postalAddress)->toBeNull();
});
