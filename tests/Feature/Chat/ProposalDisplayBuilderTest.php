<?php

declare(strict_types=1);

use App\Features\OnboardSeed;
use App\Models\CustomAttribute;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Enums\ProposalEntity;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\Tools\ProposalDisplayBuilder;
use Relaticle\Chat\Support\AttributeIcon;
use Relaticle\Chat\Tools\CustomAttribute\CreateCustomAttributeTool;

mutates(ProposalDisplayBuilder::class, AttributeIcon::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    $this->user = User::factory()->withPersonalWorkspace()->create();
});

it('builds company display with title, name row, and custom link rows', function (): void {
    $linkedinField = CustomAttribute::query()
        ->where('tenant_id', $this->user->currentWorkspace->getKey())
        ->where('entity_type', 'company')
        ->where('code', 'linkedin')
        ->first();

    $record = [
        'name' => 'Acme Corp',
        'account_owner_id' => null,
        'custom_attributes' => $linkedinField !== null
            ? ['linkedin' => ['https://linkedin.com/company/acme']]
            : [],
    ];

    /** @var ProposalDisplayBuilder $builder */
    $builder = resolve(ProposalDisplayBuilder::class);
    $display = $builder->build($this->user, ProposalEntity::Company, $record, []);

    expect($display['title'])->toBe('Create Company')
        ->and($display['summary'])->toBe('Create company "Acme Corp"')
        ->and($display['fields'])->toBeArray();

    $nameRow = collect($display['fields'])->firstWhere('label', 'Name');
    expect($nameRow)->not->toBeNull()
        ->and($nameRow['value'])->toBe('Acme Corp');

    if ($linkedinField !== null) {
        $linkedinRow = collect($display['fields'])->firstWhere('label', 'LinkedIn');
        expect($linkedinRow)->not->toBeNull()
            ->and($linkedinRow)->toHaveKey('type')
            ->and($linkedinRow['type'])->toBe('link');
    }
});

it('gives each row the icon of its field, as the record page does', function (): void {
    $display = resolve(ProposalDisplayBuilder::class)->build($this->user, ProposalEntity::Company, [
        'name' => 'Acme Corp',
        'account_owner_id' => (string) $this->user->getKey(),
        'custom_attributes' => ['domains' => ['acme.com']],
    ], [['label' => 'Linked people', 'value' => 'Jane Doe']]);

    expect(collect($display['fields'])->mapWithKeys(fn (array $row): array => [$row['label'] => $row['attribute_icon'] ?? null])->all())->toBe([
        'Name' => 'lucide-type',
        'Account Owner' => 'lucide-user',
        'Linked people' => 'lucide-user',
        'Domains' => 'lucide-globe',
    ]);

    $invite = resolve(ProposalDisplayBuilder::class)->build($this->user, ProposalEntity::WorkspaceInvitation, [
        'email' => 'dana@example.com',
    ], [['label' => 'Role', 'value' => 'Member']]);

    expect(collect($invite['fields'])->mapWithKeys(fn (array $row): array => [$row['label'] => $row['attribute_icon'] ?? null])->all())->toBe([
        'Email' => 'lucide-mail',
        'Role' => 'lucide-shield',
    ]);
});

it('leaves a row that draws its own icon to that icon', function (): void {
    $conversationId = (string) Str::uuid7();
    DB::table('agent_conversations')->insert(['id' => $conversationId, 'participant_type' => 'user', 'participant_id' => (string) $this->user->getKey(), 'workspace_id' => $this->user->currentWorkspace->getKey(), 'title' => '', 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($this->user);

    resolve(CreateCustomAttributeTool::class)
        ->setConversationId($conversationId)
        ->handle(new Request(['records' => [['entity_type' => 'company', 'name' => 'Tier', 'type' => 'select', 'options' => ['Gold', 'Silver']]]]));

    $rows = collect(PendingAction::query()->where('conversation_id', $conversationId)->sole()->display_data['fields'])->keyBy('label');

    expect($rows['Type'])->toHaveKey('icon')->not->toHaveKey('attribute_icon')
        ->and($rows['Options'])->toMatchArray(['attribute_icon' => 'lucide-list', 'keeps_label' => true]);
});

it('carries forward read-only core rows not owned by the builder', function (): void {
    $record = [
        'name' => 'Jane Doe',
        'custom_attributes' => [],
    ];

    $existingFields = [
        ['label' => 'Company', 'value' => 'Acme'],
    ];

    /** @var ProposalDisplayBuilder $builder */
    $builder = resolve(ProposalDisplayBuilder::class);
    $display = $builder->build($this->user, ProposalEntity::People, $record, $existingFields);

    $labels = collect($display['fields'])->pluck('label')->all();

    expect($labels)->toContain('Name')
        ->and($labels)->toContain('Company');
});

it('does not duplicate custom rows when existingFields already has a type-bearing row', function (): void {
    $record = [
        'name' => 'Acme Corp',
        'custom_attributes' => [],
    ];

    $existingFields = [
        ['label' => 'LinkedIn', 'type' => 'link', 'new' => 'https://linkedin.com/company/acme'],
    ];

    /** @var ProposalDisplayBuilder $builder */
    $builder = resolve(ProposalDisplayBuilder::class);
    $display = $builder->build($this->user, ProposalEntity::Company, $record, $existingFields);

    $linkedinRows = collect($display['fields'])->filter(fn (array $r): bool => ($r['label'] ?? '') === 'LinkedIn')->values()->all();

    expect($linkedinRows)->toBeEmpty();
});

it('keeps a badge row on a card that carries no custom attributes', function (ProposalEntity $entity, string $label, string $icon): void {
    $row = ['label' => $label, 'value' => 'Hot, Cold', 'type' => 'badges', 'values' => ['Hot', 'Cold']];

    $display = resolve(ProposalDisplayBuilder::class)->build($this->user, $entity, ['name' => 'Pipeline'], [$row]);

    expect($display['fields'])->toContain([...$row, 'attribute_icon' => $icon, 'keeps_label' => true]);
})->with([
    'saved view filters' => [ProposalEntity::SavedView, 'Filters', 'lucide-funnel'],
    'custom attribute options' => [ProposalEntity::CustomAttribute, 'Options', 'lucide-list'],
]);

it('does not duplicate a custom row when the stored display row carries no type key', function (): void {
    $linkedinField = CustomAttribute::query()
        ->where('tenant_id', $this->user->currentWorkspace->getKey())
        ->where('entity_type', 'company')
        ->where('code', 'linkedin')
        ->first();

    if ($linkedinField === null) {
        $this->markTestSkipped('linkedin custom attribute not seeded for this tenant');
    }

    $record = [
        'name' => 'Acme Corp',
        'custom_attributes' => ['linkedin' => ['https://linkedin.com/company/acme']],
    ];

    // Mirrors what Create*Tool::buildRecordDisplay persists: a custom-attribute row keyed by
    // {label, new} with NO `type` key. The rebuild re-derives the same field, so without
    // label-based dedup the card renders LinkedIn twice.
    $existingFields = [
        ['label' => 'LinkedIn', 'new' => 'https://linkedin.com/company/acme'],
    ];

    /** @var ProposalDisplayBuilder $builder */
    $builder = resolve(ProposalDisplayBuilder::class);
    $display = $builder->build($this->user, ProposalEntity::Company, $record, $existingFields);

    $linkedinRows = collect($display['fields'])->filter(fn (array $r): bool => ($r['label'] ?? '') === 'LinkedIn')->values()->all();

    expect($linkedinRows)->toHaveCount(1)
        ->and($linkedinRows[0])->toHaveKey('type')
        ->and($linkedinRows[0]['type'])->toBe('link');
});

it('drops a stored English title row once, in every language', function (string $locale): void {
    Lang::addLines(['enums/proposal-entity.title_label.title' => 'Titre', 'enums/proposal-entity.title_label.name' => 'Nom'], 'fr');
    Lang::addLines(['enums/proposal-entity.title_label.title' => 'Titel', 'enums/proposal-entity.title_label.name' => 'Name'], 'de');
    app()->setLocale($locale);

    $stored = [['label' => 'Title', 'value' => 'Call Jane'], ['label' => 'Priority', 'value' => 'High']];

    $display = resolve(ProposalDisplayBuilder::class)->build($this->user, ProposalEntity::Task, ['title' => 'Call Jane', 'custom_attributes' => []], $stored);

    expect(collect($display['fields'])->where('code', 'title'))->toHaveCount(1)
        ->and(collect($display['fields'])->where('value', 'Call Jane'))->toHaveCount(1)
        ->and(collect($display['fields'])->firstWhere('label', 'Priority'))->not->toBeNull();
})->with(['fr', 'de']);

it('exposes the stable title code on every receipt', function (): void {
    expect(ProposalEntity::receipts()['task']['titleKey'])->toBe('title');
});
