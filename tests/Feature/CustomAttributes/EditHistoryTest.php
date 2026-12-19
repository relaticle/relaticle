<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\SetCustomAttributeValue;
use App\Enums\WorkspaceRole;
use App\Filament\Resources\PeopleResource\Pages\ListPeople;
use App\Filament\Resources\PeopleResource\Pages\ViewPeople;
use App\Models\CustomAttribute;
use App\Models\CustomAttributeValue;
use App\Models\People;
use App\Models\User;
use App\Queries\CustomAttributes\ValueHistoryQuery;
use App\Support\ActivityLog\MergedActivityRenderer;
use Dom\HTMLDocument;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
use Livewire\Livewire;
use Relaticle\Chat\Models\PendingAction;
use Relaticle\Chat\Services\PendingActionService;
use Relaticle\Chat\Tools\People\UpdatePersonTool;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\CustomAttributes\Filament\Integration\Support\ValueMenuTarget;
use Relaticle\CustomAttributes\Livewire\ValueMenu;
use Relaticle\CustomAttributes\Services\TenantContextService;
use Relaticle\Enrichment\Agents\AutofillAgent;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Symfony\Component\HttpKernel\Exception\HttpException;

mutates(
    ValueMenu::class,
    ValueMenuTarget::class,
    ValueHistoryQuery::class,
    SetCustomAttributeValue::class,
    MergedActivityRenderer::class,
);

beforeEach(function (): void {
    Queue::fake([EnrichNewRecord::class]);
    Http::preventStrayRequests();
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Manuk Minasyan']);
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
    Filament::setTenant($this->workspace);
    TenantContextService::setTenantId($this->workspace->getKey());
    $this->person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Nora Reyes']);
    $this->jobTitle = enrichedAttribute($this->workspace, 'people', 'job_title');
    $this->key = ValueMenuTarget::key($this->person);
});

it('lists a value\'s changes newest first with who and when', function (): void {
    $this->user->update(['timezone' => 'Asia/Tokyo']);
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $edit = fn (string $title) => livewire(ViewPeople::class, ['record' => $this->person->id])
        ->callAction(TestAction::make('edit')->schemaComponent('recordActions', schema: 'infolist'), data: [
            'name' => 'Nora Reyes',
            'custom_attributes' => ['job_title' => $title],
        ])
        ->assertHasNoActionErrors();

    $this->travelTo('2026-12-18 08:46:00');
    $edit('Founder');
    $this->travelTo('2026-12-18 16:23:00');
    $edit('Advisor');

    $menu = livewire(ValueMenu::class)->call('loadHistory', $this->key, $this->jobTitle->id);

    expect($menu->get('entries'))->toBe([
        ['source' => 'user', 'actor' => 'Manuk Minasyan', 'avatar' => $this->user->profile_photo_url, 'at' => '19 Dec 2026 1:23 AM', 'value' => 'Advisor'],
        ['source' => 'user', 'actor' => 'Manuk Minasyan', 'avatar' => $this->user->profile_photo_url, 'at' => '18 Dec 2026 5:46 PM', 'value' => 'Founder'],
    ]);
    $menu->assertSeeHtml('data-value-history-entry')->assertSee(['Updated:', 'Advisor', '19 Dec 2026 1:23 AM']);
});

it('names Enrichment and AI autofill as the actor', function (): void {
    config([
        'enrichment.allowance' => 500,
        'enrichment.live' => true,
        'enrichment.treg.token' => 'offline-only',
        'enrichment.treg.org' => 42,
        'enrichment.treg.daily_micro' => 100000,
    ]);
    storedProfile($this->person, ['headline' => 'Head of Growth']);
    $this->artisan('enrichment:attributes', ['--force' => true])->assertSuccessful();
    $description = enrichedAttribute($this->workspace, 'people', 'description');

    $pricing = mappingAttribute($this->workspace, 'people', 'Pricing model', 'text');
    $pricing->update(['settings' => new CustomAttributeSettingsData(additional: ['autofill' => ['mode' => 'ai', 'prompt' => 'Name the pricing model.']])]);
    AutofillAgent::fake([['value' => 'Usage based', 'confidence' => 0.8, 'sources' => []]]);
    livewire(ViewPeople::class, ['record' => $this->person->id])
        ->callAction(TestAction::make('autofill')->schemaComponent('quickActions', schema: 'infolist'));

    $actor = fn (CustomAttribute $attribute): array => array_map(
        static fn (array $entry): array => [$entry['source'], $entry['actor'], $entry['avatar'], $entry['value']],
        livewire(ValueMenu::class)->call('loadHistory', $this->key, $attribute->id)->get('entries'),
    );
    expect($actor($description))->toBe([['enrichment', 'Enrichment', null, 'Head of Growth']])
        ->and($actor($pricing->fresh()))->toBe([['ai_inferred', 'AI autofill', null, 'Usage based']]);

    Livewire::withoutLazyLoading();
    $feed = preg_replace('/\s+/', ' ', strip_tags(livewire(ViewPeople::class, ['record' => $this->person->id])->html()));
    expect($feed)->toContain('Enrichment changed Description')
        ->toContain('Head of Growth')
        ->toContain('AI autofill changed Pricing model')
        ->toContain('Usage based')
        ->not->toContain('Via Enrichment')
        ->not->toContain('Via AI autofill');
});

it('pastes and clears a value from the menu and logs both', function (): void {
    $menu = livewire(ValueMenu::class);

    $menu->call('paste', $this->key, $this->jobTitle->id, 'Founder')->assertReturned(true);
    expect(mappedValue($this->person, $this->jobTitle))->toBe('Founder');

    $menu->call('clear', $this->key, $this->jobTitle->id)->assertReturned(true);
    expect(mappedValue($this->person, $this->jobTitle))->toBeNull();

    expect(array_column($menu->call('loadHistory', $this->key, $this->jobTitle->id)->get('entries'), 'value'))->toBe([null, 'Founder']);
    $menu->assertSee('Cleared');
});

it('stamps a clear from the menu, never a blank written with a new record, and lifts it when a value returns', function (): void {
    $this->travelTo('2026-12-19 09:00:00');
    $menu = livewire(ValueMenu::class);
    $created = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ray Okafor', 'custom_attributes' => ['job_title' => null]]);
    $stamp = fn (People $person): ?string => CustomAttributeValue::query()->where('entity_id', $person->id)
        ->where('custom_attribute_id', $this->jobTitle->id)->sole()->cleared_at?->toDateTimeString();

    expect($stamp($created))->toBeNull();

    $menu->call('paste', $this->key, $this->jobTitle->id, 'Founder')->assertReturned(true);
    expect($stamp($this->person))->toBeNull();

    $menu->call('clear', $this->key, $this->jobTitle->id)->assertReturned(true);
    expect($stamp($this->person))->toBe('2026-12-19 09:00:00');

    $this->travel(1)->hour();
    $menu->call('clear', $this->key, $this->jobTitle->id)->assertReturned(true);
    expect($stamp($this->person))->toBe('2026-12-19 09:00:00');

    $menu->call('paste', $this->key, $this->jobTitle->id, 'Advisor')->assertReturned(true);
    expect($stamp($this->person))->toBeNull();
});

it('stamps a clear when a member approves an assistant clear', function (): void {
    $this->travelTo('2026-12-19 09:00:00');
    livewire(ValueMenu::class)->call('paste', $this->key, $this->jobTitle->id, 'Founder')->assertReturned(true);
    $conversation = (string) str()->uuid7();
    DB::table('agent_conversations')->insert([
        'id' => $conversation, 'participant_type' => 'user', 'participant_id' => (string) $this->user->getKey(),
        'workspace_id' => $this->workspace->getKey(), 'title' => '', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $tool = resolve(UpdatePersonTool::class);
    $tool->setConversationId($conversation);
    $tool->handle(new Request(['records' => [['id' => (string) $this->person->id, 'custom_attributes' => ['job_title' => null]]]]));

    resolve(PendingActionService::class)->approve(PendingAction::query()->where('conversation_id', $conversation)->sole(), $this->user);

    expect(CustomAttributeValue::query()->where('entity_id', $this->person->id)->where('custom_attribute_id', $this->jobTitle->id)->sole())
        ->string_value->toBeNull()
        ->source->toBe(WriteSource::Ai)
        ->cleared_at->toDateTimeString()->toBe('2026-12-19 09:00:00');
});

it('refuses to paste or clear for a viewer and on a read-only attribute', function (): void {
    livewire(ValueMenu::class)->call('paste', $this->key, $this->jobTitle->id, 'Founder');
    $this->jobTitle->update(['settings' => new CustomAttributeSettingsData(read_only: true)]);

    livewire(ValueMenu::class)->call('clear', $this->key, $this->jobTitle->id)->assertReturned(false)->assertNotified();
    expect(mappedValue($this->person, $this->jobTitle))->toBe('Founder');

    $this->jobTitle->update(['settings' => new CustomAttributeSettingsData]);
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $this->actingAs($viewer);

    livewire(ValueMenu::class)->call('clear', $this->key, $this->jobTitle->id)->assertReturned(false)->assertNotified();
    livewire(ValueMenu::class)->call('paste', $this->key, $this->jobTitle->id, 'Advisor')->assertReturned(false);
    expect(mappedValue($this->person, $this->jobTitle))->toBe('Founder')
        ->and(livewire(ValueMenu::class)->call('loadHistory', $this->key, $this->jobTitle->id)->get('entries'))->toHaveCount(1);
    livewire(ListPeople::class)->assertSeeHtml('data-value-menu-locked');
});

it('pastes what it copied for every kind of value', function (string $type, array $options, mixed $value): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', $type);
    foreach ($options as $order => $option) {
        $attribute->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => $option, 'sort_order' => $order]);
    }
    $ids = $attribute->options()->pluck('id', 'name');
    $stored = is_array($value) ? array_map(fn (string $name): string => $ids[$name], $value) : ($ids[$value] ?? $value);
    $this->person->saveCustomAttributes(['answer' => $stored]);
    $target = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ray Okafor']);

    $html = HTMLDocument::createFromString(livewire(ListPeople::class)->loadTable()->html(), LIBXML_NOERROR);
    $copied = $html->querySelector("[data-value-menu=\"{$attribute->id}\"][data-value-menu-record=\"{$this->key}\"]")?->getAttribute('data-value-menu-copy');
    livewire(ValueMenu::class)->call('paste', ValueMenuTarget::key($target), $attribute->id, $copied)->assertReturned(true);

    expect($copied)->not->toBeNull()
        ->and(mappedValue($target, $attribute))->not->toBeNull()->toBe(mappedValue($this->person, $attribute));
})->with([
    'number' => ['number', [], 1234],
    'currency' => ['currency', [], 1234.5],
    'select' => ['select', ['Solar', 'Wind, offshore'], 'Wind, offshore'],
    'multi-select' => ['multi-select', ['Solar', 'Wind, offshore', 'Hydro'], ['Wind, offshore', 'Hydro']],
    'toggle on' => ['toggle', [], true],
    'toggle off' => ['toggle', [], false],
]);

it('pastes a copied date or time back unchanged in the member\'s locale and zone', function (string $type, string $locale, string $zone, string $stored, string $shown): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));
    $this->user->update(['timezone' => $zone]);
    app()->setLocale($locale);
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', $type);
    $this->person->saveCustomAttributes(['answer' => $stored]);
    $target = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Ray Okafor']);

    $html = HTMLDocument::createFromString(livewire(ListPeople::class)->loadTable()->html(), LIBXML_NOERROR);
    $copied = $html->querySelector("[data-value-menu=\"{$attribute->id}\"][data-value-menu-record=\"{$this->key}\"]")?->getAttribute('data-value-menu-copy');
    livewire(ValueMenu::class)->call('paste', ValueMenuTarget::key($target), $attribute->id, $copied)->assertReturned(true);

    expect($copied)->toBe($shown)
        ->and((string) mappedValue($target, $attribute))->toBe((string) mappedValue($this->person, $attribute));
})->with([
    '5 March in Spanish' => ['date', 'es', 'UTC', '2026-03-05', '05/03/2026'],
    '19 December in Spanish' => ['date', 'es', 'UTC', '2026-12-19', '19/12/2026'],
    '14:00 four hours ahead of UTC' => ['date-time', 'en', 'Asia/Dubai', '2026-12-19 10:00:00', 'Dec 19, 2026 14:00'],
]);

it('keeps a pasted option name that holds a comma whole', function (): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', 'multi-select');
    foreach (['Acme, Inc', 'Birch'] as $order => $option) {
        $attribute->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => $option, 'sort_order' => $order]);
    }

    livewire(ValueMenu::class)->call('paste', $this->key, $attribute->id, 'Acme, Inc')->assertReturned(true);

    expect(mappedValue($this->person, $attribute))->toBe([$attribute->options()->where('name', 'Acme, Inc')->value('id')]);
});

it('reads a pasted yes or no in every language and as true, false, 1 or 0', function (string $pasted, bool $stored): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Answer', 'toggle');

    livewire(ValueMenu::class)->call('paste', $this->key, $attribute->id, $pasted)->assertReturned(true);

    expect(mappedValue($this->person, $attribute))->toBe($stored);
})->with([
    'Ja' => ['Ja', true],
    'Sí' => ['Sí', true],
    'Oui' => ['Oui', true],
    'Sì' => ['Sì', true],
    'true' => ['true', true],
    '1' => ['1', true],
    'Nein' => ['Nein', false],
    'Non' => ['Non', false],
    'false' => ['false', false],
    '0' => ['0', false],
]);

it('offers the menu on email and link values in the table and on the record page', function (string $code, array $value, string $copied): void {
    $attribute = enrichedAttribute($this->workspace, 'people', $code);
    $this->person->saveCustomAttributes([$code => $value]);
    $selector = "[data-value-menu=\"{$attribute->id}\"][data-value-menu-record=\"{$this->key}\"]";

    foreach ([livewire(ListPeople::class), livewire(ViewPeople::class, ['record' => $this->person->id])] as $page) {
        expect(HTMLDocument::createFromString($page->html(), LIBXML_NOERROR)->querySelector($selector)?->getAttribute('data-value-menu-copy'))->toBe($copied);
    }
})->with([
    'email' => ['emails', ['nora@birch.test'], 'nora@birch.test'],
    'two emails' => ['emails', ['nora@birch.test', 'nora@home.test'], "nora@birch.test\nnora@home.test"],
    'link' => ['linkedin', ['https://www.linkedin.com/in/nora'], 'https://www.linkedin.com/in/nora'],
]);

it('shows why a paste was refused', function (): void {
    $attribute = mappingAttribute($this->workspace, 'people', 'Seats', 'number');

    livewire(ValueMenu::class)->call('paste', $this->key, $attribute->id, 'twelve')
        ->assertReturned(false)
        ->assertNotified(Notification::make()->danger()->title('The value was not saved')->body('The Seats field must be a number.'));
});

it('refuses an attribute from another workspace or record type', function (string $owner): void {
    $other = match ($owner) {
        'workspace' => enrichedAttribute(User::factory()->withWorkspace()->create()->currentWorkspace, 'people', 'job_title'),
        'record type' => mappingAttribute($this->workspace, 'company', 'Job title', 'text'),
    };

    expect(fn () => CustomAttributes::writeValue($this->person, $other, 'Founder'))
        ->toThrow(fn (HttpException $error) => expect($error->getStatusCode())->toBe(403));
    expect(mappedValue($this->person, $this->jobTitle))->toBeNull()
        ->and(CustomAttributeValue::query()->withoutGlobalScopes()->where('custom_attribute_id', $other->id)->exists())->toBeFalse();
})->with(['workspace', 'record type']);

it('adds no query to the people table', function (): void {
    foreach (range(1, 9) as $row) {
        $person = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => "Person {$row}"]);
        $person->saveCustomAttributes(['job_title' => "Title {$row}"]);
        $person->saveCustomAttributes(['job_title' => "Title {$row} again"]);
    }
    $renderQueries = function (): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $html = livewire(ListPeople::class)->assertSee('Title 1 again')->html();
        DB::disableQueryLog();

        return [array_column(DB::getQueryLog(), 'query'), substr_count($html, 'data-value-menu=')];
    };
    CustomAttributes::writeValuesUsing(null);
    livewire(ListPeople::class);

    [$withoutMenu, $plainCells] = $renderQueries();
    CustomAttributes::writeValuesUsing(fn (): null => null);
    [$withMenu, $menuCells] = $renderQueries();

    expect($menuCells)->toBeGreaterThanOrEqual(10)
        ->and($plainCells)->toBe(0)
        ->and($withMenu)->toBe($withoutMenu);
});

it('reads value history without a Filament tenant bound and rejects mismatched attributes', function (): void {
    livewire(ValueMenu::class)->call('paste', $this->key, $this->jobTitle->id, 'Founder')->assertReturned(true);
    $companySameCode = mappingAttribute($this->workspace, 'company', 'Job title', 'text');

    Filament::setTenant(null);

    $query = resolve(ValueHistoryQuery::class);
    expect($query->changes($this->user, $this->person, $this->jobTitle))->toHaveCount(1)
        ->and($query->changes($this->user, $this->person, $companySameCode))->toBe([]);
});

it('does not crash when pasting a string into an active attribute of a retired field type', function (): void {
    $retired = CustomAttribute::factory()->create([
        'tenant_id' => $this->workspace->getKey(),
        'entity_type' => 'people',
        'type' => 'file-upload',
        'code' => 'legacy_file',
        'name' => 'Legacy file',
    ]);

    livewire(ValueMenu::class)->call('paste', $this->key, $retired->id, 'resume.pdf');
    expect(true)->toBeTrue();
});
