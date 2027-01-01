<?php

declare(strict_types=1);

use App\Actions\CustomAttributes\CreateCustomAttribute;
use App\Domain\Notes\Queries\NotePeriodsQuery;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Enums\WorkspaceRole;
use App\Models\Company;
use App\Models\Export;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\SavedView;
use App\Models\User;
use App\Models\Workspace;
use App\Web\Notes\Controllers\NoteCardsController;
use App\Web\Notes\Presenters\NoteCards;
use App\Web\Notes\Support\RequestedNotes;
use App\Web\Notes\ViewModels\NoteCardsViewModel;
use App\Web\Records\Support\OpenFormAddress;
use App\Web\Records\Support\OpenPageAddress;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;

mutates(NoteCardsController::class, NoteCards::class, NoteCardsViewModel::class, NotePeriodsQuery::class, RequestedNotes::class, RecordTableQuery::class, OpenFormAddress::class, OpenPageAddress::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);
    $this->url = route('app.notes.index', $this->workspace);
    $this->foreign = fn (): Workspace => User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->note = fn (string $title, array $attributes = []): Note => Note::factory()->for($this->workspace)->create(['title' => $title, ...$attributes]);
    $this->loaded = function (string $url, string $prop): array {
        $this->get($url)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where($prop, fn (Collection $found): bool => ($this->found = $found->all()) !== []));

        return $this->found;
    };
    $this->cards = fn (array $query = []): array => ($this->loaded)("{$this->url}?".http_build_query(['view' => 'cards', ...$query]), 'cards');
    $this->titles = fn (array $query = []): array => array_column(($this->cards)($query)['data'], 'title');
    $this->state = fn (int $perPage, array $rules = []): array => ['columns' => [], 'sort' => null, 'rules' => $rules, 'deleted' => null, 'grouping' => null, 'perPage' => $perPage, 'widths' => [], 'labels' => [], 'pinned' => []];
});

it('shows each note of the workspace as a card with its text, its first record and who wrote it', function (): void {
    Note::factory()->for(($this->foreign)())->create();
    $note = ($this->note)('Kickoff call', ['creator_id' => $this->user->id, 'custom_attributes' => ['body' => '<p>Wants a <strong>pilot</strong></p><p>in May</p>']]);
    $note->companies()->attach(Company::factory()->for($this->workspace)->create(['name' => 'Acme']));
    $note->people()->attach(People::factory()->for($this->workspace)->create(['name' => 'Ada']));
    $note->opportunities()->attach(Opportunity::factory()->for($this->workspace)->create(['name' => 'Acme rollout']));

    $this->get("{$this->url}?view=cards")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Notes/Index')
        ->where('entity', 'note')
        ->where('opensInForm', true)
        ->where('views.active', 'cards'));

    ['data' => $cards, 'total' => $total] = ($this->cards)();
    expect($total)->toBe(1)
        ->and($cards[0])->toMatchArray(['id' => $note->id, 'title' => 'Kickoff call', 'text' => 'Wants a pilot in May', 'deleted' => false, 'more' => 2])
        ->and($cards[0]['record']['name'])->toBe('Ada')
        ->and($cards[0]['creator']['name'])->toBe($this->user->name);
});

it('groups the notes by when they were made for the reader and counts them over every page', function (): void {
    $this->user->update(['timezone' => 'Asia/Yerevan']);
    $this->travelTo('2026-11-13 10:00:00');
    $made = [
        'This morning' => ['2026-11-13 09:00:00', 'today'],
        'Just after midnight' => ['2026-11-12 20:30:00', 'today'],
        'Just before midnight' => ['2026-11-12 19:30:00', 'this_week'],
        'Last week' => ['2026-11-04 12:00:00', 'this_month'],
        'In February' => ['2026-02-10 12:00:00', 'this_year'],
        'Last year' => ['2025-06-10 12:00:00', 'earlier'],
    ];
    array_walk($made, fn (array $when, string $title): Note => ($this->note)($title, ['created_at' => $when[0]]));
    Note::factory()->for($this->workspace)->count(24)->create(['created_at' => '2024-01-10 12:00:00']);

    $cards = ($this->cards)();

    expect(array_slice(array_column($cards['data'], 'period', 'title'), 0, 6))->toBe(array_map(fn (array $when): string => $when[1], $made))
        ->and($cards['data'])->toHaveCount(24)
        ->and($cards['counts'])->toBe(['today' => 2, 'this_week' => 1, 'this_month' => 1, 'this_year' => 1, 'earlier' => 25]);
});

it('counts a note once when the week began in the month and the year before', function (): void {
    $this->travelTo('2027-01-01 10:00:00');
    array_map(fn (string $made): Note => ($this->note)($made, ['created_at' => $made]), ['2027-01-01 09:00:00', '2026-12-30 12:00:00', '2026-12-29 12:00:00', '2026-12-10 12:00:00']);

    $cards = ($this->cards)();

    expect(array_column($cards['data'], 'period'))->toBe(['today', 'this_week', 'this_week', 'earlier'])
        ->and($cards['counts'])->toBe(['today' => 1, 'this_week' => 2, 'this_month' => 0, 'this_year' => 0, 'earlier' => 1]);
});

it('finds cards by every word of the search, by source and among the deleted ones', function (): void {
    ($this->note)('Acme renewal call', ['creation_source' => CreationSource::WEB]);
    ($this->note)('Acme kickoff', ['creation_source' => CreationSource::API]);
    ($this->note)('Globex renewal', ['creation_source' => CreationSource::API, 'deleted_at' => now()]);
    $asked = fn (array $query): array => collect(($this->titles)($query))->sort()->values()->all();

    expect($asked([]))->toBe(['Acme kickoff', 'Acme renewal call'])
        ->and($asked(['search' => ' call  ACME ']))->toBe(['Acme renewal call'])
        ->and($asked(['filters' => ['creation_source' => ['values' => ['api']]]]))->toBe(['Acme kickoff'])
        ->and($asked(['filters' => ['trashed' => ['value' => '1']]]))->toBe(['Acme kickoff', 'Acme renewal call', 'Globex renewal'])
        ->and($asked(['search' => 'renewal', 'filters' => ['creation_source' => ['values' => ['api']], 'trashed' => ['value' => '0']]]))->toBe(['Globex renewal'])
        ->and(($this->cards)(['search' => 'renewal'])['counts']['today'])->toBe(1);
});

it('keeps the page size a member picked and takes no other', function (): void {
    Note::factory()->for($this->workspace)->count(30)->create();

    expect(($this->cards)()['data'])->toHaveCount(24)
        ->and(($this->cards)(['perPage' => 48])['data'])->toHaveCount(30)
        ->and(($this->cards)()['data'])->toHaveCount(30);

    $this->get("{$this->url}?view=cards&perPage=5000")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('table.perPage', 48));
});

it('shows the last page when the one asked for is gone', function (): void {
    Note::factory()->for($this->workspace)->count(30)->create();

    expect(($this->cards)(['page' => 9]))->page->toBe(2)->data->toHaveCount(6)
        ->and(($this->loaded)("{$this->url}/list?page=9", 'rows'))->page->toBe(2)->data->toHaveCount(5);
});

it('exports the notes the cards show, not the ones the list was left on', function (): void {
    Storage::fake('local');
    ($this->note)('Acme renewal');
    ($this->note)('Globex renewal');
    ($this->note)('Kickoff');
    $exported = function (array $query): array {
        $filters = $this->get("{$this->url}?".http_build_query(['view' => 'cards', ...$query]))->inertiaProps('exportQuery');
        $this->postJson("{$this->url}/export?{$filters}", ['columns' => [['name' => 'title', 'label' => 'Title']]])->assertOk();
        $csv = Storage::disk('local')->get(Export::query()->latest('id')->firstOrFail()->getFileDirectory().'/0000000000000001.csv');

        return collect(explode("\n", trim($csv)))->map(fn (string $line): string => trim($line, '"'))->sort()->values()->all();
    };
    $this->put("{$this->url}/table", ['state' => ($this->state)(25, [['field' => 'title', 'condition' => 'contains', 'value' => 'Globex']])])->assertSessionHasNoErrors();

    expect(array_column(($this->loaded)("{$this->url}/list", 'rows')['data'], 'id'))->toHaveCount(1)
        ->and($exported(['search' => 'renewal']))->toBe(['Acme renewal', 'Globex renewal'])
        ->and($exported([]))->toBe(['Acme renewal', 'Globex renewal', 'Kickoff']);
});

it('lists the notes in a table of their own with every record each belongs to', function (): void {
    Note::factory()->for(($this->foreign)())->create();
    $note = ($this->note)('Kickoff call');
    $note->companies()->attach(Company::factory()->for($this->workspace)->create(['name' => 'Acme']));
    $note->people()->attach(People::factory()->for($this->workspace)->create(['name' => 'Ada']));

    $this->get("{$this->url}/list")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Records/Index')
        ->where('entity', 'note')
        ->where('opensInForm', true)
        ->where('urls.list', $this->url)
        ->where('views.active', 'list'));

    $rows = ($this->loaded)("{$this->url}/list", 'rows');
    expect($rows['total'])->toBe(1)
        ->and($rows['data'][0]['cells']['title']['text'])->toBe('Kickoff call')
        ->and(array_column($rows['data'][0]['cells']['relations']['records'], 'name'))->toEqualCanonicalizing(['Acme', 'Ada']);
});

it('opens the first view of the member for a bare address and keeps both views open by name', function (): void {
    $this->get($this->url)->assertOk();
    $this->get("{$this->url}/list")->assertOk();

    $this->put("{$this->url}/views/order", ['order' => ['list', 'cards']])->assertRedirect("{$this->url}/list");

    $this->get($this->url)->assertRedirect("{$this->url}/list");
    $this->get("{$this->url}?view=cards")->assertOk();
});

it('opens no page of its own for a note and sends an old link to the form', function (string $page): void {
    $note = ($this->note)('Kickoff call');

    $this->get("{$this->url}/{$note->id}")->assertNotFound();
    $this->get("{$this->url}{$page}?tableAction=edit&tableActionRecord={$note->id}")->assertRedirect("{$this->url}{$page}?note={$note->id}");
    $this->get("{$this->url}{$page}?note={$note->id}")->assertOk();
})->with(['cards' => '', 'list' => '/list']);

it('stays on the same cards after a view is renamed, copied, ordered or deleted there', function (): void {
    $view = SavedView::factory()->for($this->workspace)->for($this->user)->create(['entity' => CrmEntity::Note, 'name' => 'Mine']);
    $address = "{$this->url}?view=cards&search=renewal&page=2";
    $change = fn (string $method, string $path, array $data = []): TestResponse => $this->from($address)->{$method}("{$this->url}/views/{$path}", ['layout' => 'cards', ...$data])->assertSessionHasNoErrors()->assertRedirect($address);

    $change('put', $view->id, ['name' => 'Ours']);
    $change('post', "{$view->id}/copy");
    $change('put', 'order', ['order' => [$view->id, 'cards', 'list']]);
    expect(collect($this->get($address)->inertiaProps('views.entries'))->pluck('layout', 'label')->all())->toBe(['Ours' => 'list', 'Cards' => 'cards', 'All notes' => 'list', 'Ours copy' => 'list']);

    $change('delete', $view->id, ['state' => ($this->state)(24)]);
    expect(array_column($this->get($address)->inertiaProps('views.entries'), 'label'))->not->toContain('Ours');
});

it('keeps the notes of a workspace closed to members of another', function (): void {
    $stranger = ($this->foreign)()->owner;
    $note = ($this->note)('Kickoff call');

    $this->actingAs($stranger)->get($this->url)->assertNotFound();
    $this->get("{$this->url}/list")->assertNotFound();
    $this->getJson("{$this->url}/forms/note/{$note->id}")->assertNotFound();
});

it('refuses a viewer every change of a note', function (): void {
    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);
    $note = ($this->note)('Kickoff call');
    $this->actingAs($viewer);

    expect(($this->titles)())->toBe(['Kickoff call']);
    $this->putJson("{$this->url}/forms/note/{$note->id}", ['title' => 'Changed', 'relations' => []])->assertForbidden();
    $this->postJson("{$this->url}/records/delete", ['ids' => [$note->id]])->assertForbidden();
    expect($note->fresh()->title)->toBe('Kickoff call');
});

it('deletes, restores and force deletes only notes of the workspace', function (): void {
    $foreign = Note::factory()->for(($this->foreign)())->create();
    $note = ($this->note)('Kickoff call');
    $change = fn (string $change): TestResponse => $this->postJson("{$this->url}/records/{$change}", ['ids' => [$note->id, $foreign->id]])->assertOk();
    $find = fn (Note $record): ?Note => Note::query()->withoutGlobalScopes()->find($record->id);

    $change('delete');
    expect($find($note)->trashed())->toBeTrue()
        ->and($find($foreign)->trashed())->toBeFalse();

    $change('restore');
    expect($find($note)->trashed())->toBeFalse();

    $change('delete');
    $change('force-delete');
    expect($find($note))->toBeNull()
        ->and($find($foreign))->not->toBeNull();
});

it('shows no text on the card of a note without a body, even when a retired attribute holds a value, and marks a deleted note', function (): void {
    $retired = app(CreateCustomAttribute::class)->execute($this->user, ['entity_type' => 'note', 'name' => 'Source', 'type' => 'text']);
    $empty = ($this->note)('Empty note', ['custom_attributes' => [$retired->code => 'Webinar']]);
    $retired->update(['active' => false]);
    $deleted = ($this->note)('Gone', ['deleted_at' => now()]);

    $cards = collect(($this->cards)(['filters' => ['trashed' => ['value' => '1']]])['data'])->keyBy('id');

    expect($cards[$empty->id])->text->toBe('')->deleted->toBeFalse()
        ->and($cards[$deleted->id]['deleted'])->toBeTrue();
});
