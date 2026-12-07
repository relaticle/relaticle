<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\CustomAttributeLink;
use App\Models\People;
use App\Models\User;
use Filament\Facades\Filament;
use Relaticle\Chat\Enums\PendingActionOperation;
use Relaticle\Chat\Enums\PendingActionStatus;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Tests\Helpers\RecordFieldFixture;

mutates(PendingActionService::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;

    $this->actingAs($this->user);
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());

    $this->field = RecordFieldFixture::record($this->workspace, 'people', 'company', 'vendors', RelationshipCardinality::ManyToMany);
});

it('stamps the signed-in user on a link written through the panel', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $company = Company::factory()->for($this->workspace)->create();

    $person->update(['custom_attributes' => ['vendors' => [$company->getKey()]]]);

    $link = CustomAttributeLink::query()->sole();

    expect($link->created_by_type)->toBe('user')
        ->and($link->created_by_id)->toBe($this->user->getKey());
});

it('stamps the proposal owner on a link written by an approval with no session', function (): void {
    $person = People::factory()->for($this->workspace)->create();
    $company = Company::factory()->for($this->workspace)->create();

    $pending = PendingAction::query()->create([
        'workspace_id' => $this->workspace->getKey(),
        'user_id' => $this->user->getKey(),
        'conversation_id' => null,
        'action_class' => 'App\\Actions\\People\\UpdatePeople',
        'operation' => PendingActionOperation::Update,
        'entity_type' => 'people',
        'action_data' => [
            '_record_id' => (string) $person->getKey(),
            '_model_class' => People::class,
            'custom_attributes' => ['vendors' => [(string) $company->getKey()]],
        ],
        'display_data' => ['title' => 'Update Person', 'summary' => 'Link a vendor', 'fields' => []],
        'status' => PendingActionStatus::Pending,
        'expires_at' => now()->addMinutes(15),
    ]);

    auth()->forgetUser();

    resolve(PendingActionService::class)->approve($pending, $this->user);

    $link = CustomAttributeLink::query()->sole();

    expect($link->created_by_type)->toBe('user')
        ->and($link->created_by_id)->toBe($this->user->getKey())
        ->and(CustomAttributes::writeContext()->actor)->toBeNull();
});
