<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Relaticle\ImportWizard\Actions\MarkImportFailed;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Http\Controllers\ImportFailureController;
use Relaticle\ImportWizard\Http\Controllers\ImportHistoryController;
use Relaticle\ImportWizard\Http\Requests\ImportHistoryRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportHistoryViewModel;
use Relaticle\ImportWizard\Models\FailedImportRow;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Queries\ImportHistoryQuery;

mutates(ImportHistoryController::class, ImportHistoryRequest::class, ImportHistoryViewModel::class, ImportHistoryQuery::class, ImportFailureController::class, MarkImportFailed::class);

beforeEach(function (): void {
    $this->elsewhere = User::factory()->withWorkspace()->create()->currentWorkspace;
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->home = "/app/{$this->workspace->slug}";
    $this->import = fn (string $file, array $attributes = []): Import => Import::factory()
        ->recycle($this->user)
        ->create(['workspace_id' => $this->workspace->getKey(), 'file_name' => $file, 'status' => ImportStatus::Completed, 'headers' => ['Name'], ...$attributes]);
    $this->props = function (array $query = []): array {
        $this->get("{$this->home}/import-history?".http_build_query($query))->assertInertia(function (AssertableInertia $page): void {
            $page->component('Imports/History');
            $this->shown = $page->toArray()['props'];
        });

        return $this->shown;
    };
    $this->files = fn (array $query = []): array => array_column(($this->props)($query)['imports']['data'], 'file');
});

it('lists the imports of the workspace that run or ran, the newest first', function (): void {
    $this->travelTo('2026-11-13 21:30:00');
    $this->user->update(['timezone' => 'Asia/Yerevan']);
    ($this->import)('running.csv', ['status' => ImportStatus::Importing]);
    ($this->import)('broken.csv', ['status' => ImportStatus::Failed, 'created_at' => now()->subHour()]);
    ($this->import)('people.csv', ['created_at' => now()->subDay(), 'total_rows' => 12500, 'created_rows' => 12000, 'updated_rows' => 400, 'skipped_rows' => 90, 'failed_rows' => 10]);
    array_map(fn (ImportStatus $status): Import => ($this->import)('unfinished.csv', ['status' => $status]), [ImportStatus::Uploading, ImportStatus::Mapping, ImportStatus::Reviewing, ImportStatus::Previewing]);
    ($this->import)('foreign.csv', ['workspace_id' => $this->elsewhere->getKey()]);

    ['data' => $imports, 'total' => $total] = ($this->props)()['imports'];

    expect($total)->toBe(3)
        ->and(array_column($imports, 'file'))->toBe(['running.csv', 'broken.csv', 'people.csv'])
        ->and(array_column(array_column($imports, 'status'), 'label'))->toBe(['Importing', 'Failed', 'Completed'])
        ->and($imports[2])->toMatchArray([
            'counts' => ['total' => '12,500', 'created' => '12,000', 'updated' => '400', 'skipped' => '90', 'failed' => '10'],
            'member' => $this->user->name,
            'failedRowsUrl' => null,
            'isStalled' => false,
        ])
        ->and($imports[2]['type']['label'])->toBe('People')
        ->and($imports[2]['created']['full'])->toContain('Nov 13, 2026');
});

it('names the status of an import in the language of the member', function (string $locale, ImportStatus $status, string $label): void {
    ($this->import)('people.csv', ['status' => $status]);
    $this->user->forceFill(['locale' => $locale])->save();

    expect(array_column(array_column(($this->props)()['imports']['data'], 'status'), 'label'))->toBe([$label]);
})->with([
    'de completed' => ['de', ImportStatus::Completed, 'Abgeschlossen'],
    'es failed' => ['es', ImportStatus::Failed, 'Fallida'],
    'fr importing' => ['fr', ImportStatus::Importing, 'Import en cours'],
    'en completed' => ['en', ImportStatus::Completed, 'Completed'],
]);

it('finds imports by file name, type and status, and turns the order around', function (): void {
    ($this->import)('Leads 100%.csv', ['created_at' => now()->subDays(3)]);
    ($this->import)('leads 1000.csv', ['created_at' => now()->subDays(2), 'entity_type' => ImportEntityType::Company]);
    ($this->import)('deals.csv', ['created_at' => now()->subDay(), 'entity_type' => ImportEntityType::Opportunity, 'status' => ImportStatus::Failed]);

    expect(($this->files)(['search' => 'LEADS']))->toBe(['leads 1000.csv', 'Leads 100%.csv'])
        ->and(($this->files)(['search' => '100%']))->toBe(['Leads 100%.csv'])
        ->and(($this->files)(['type' => 'company']))->toBe(['leads 1000.csv'])
        ->and(($this->files)(['status' => 'failed']))->toBe(['deals.csv'])
        ->and(($this->files)(['status' => 'failed', 'type' => 'company']))->toBe([])
        ->and(($this->files)(['direction' => 'asc']))->toBe(['Leads 100%.csv', 'leads 1000.csv', 'deals.csv'])
        ->and(($this->files)(['status' => 'mapping']))->toBe([]);
});

it('pages through the imports and leaves out what makes no sense in the address', function (): void {
    Import::factory()->recycle($this->user)->count(27)->create(['workspace_id' => $this->workspace->getKey(), 'status' => ImportStatus::Completed]);

    expect(($this->props)(['page' => 2])['imports'])->toMatchArray(['page' => 2, 'lastPage' => 2, 'total' => 27])
        ->and($this->shown['imports']['data'])->toHaveCount(2)
        ->and(($this->files)(['perPage' => 50]))->toHaveCount(27)
        ->and(($this->files)(['perPage' => 5000, 'type' => 'invoice', 'direction' => 'up', 'page' => -3]))->toHaveCount(25);
});

it('ends an import whose job died, and only such a one', function (): void {
    $dead = ($this->import)('dead.csv', ['status' => ImportStatus::Importing, 'updated_at' => now()->subMinutes(31)]);
    $slow = ($this->import)('slow.csv', ['status' => ImportStatus::Importing, 'updated_at' => now()->subMinutes(29)]);
    expect(array_column(($this->props)()['imports']['data'], 'isStalled', 'file'))->toBe(['slow.csv' => false, 'dead.csv' => true]);

    $this->from("{$this->home}/import-history?page=1")->post("{$this->home}/frame/imports/{$dead->id}/failure")->assertRedirect("{$this->home}/import-history?page=1");
    $this->postJson("{$this->home}/frame/imports/{$slow->id}/failure")->assertUnprocessable();

    expect($dead->refresh()->status)->toBe(ImportStatus::Failed)
        ->and($slow->refresh()->status)->toBe(ImportStatus::Importing);
});

it('hands out the rows that failed', function (): void {
    $import = ($this->import)('people.csv', ['failed_rows' => 1]);
    FailedImportRow::query()->create(['import_id' => $import->id, 'workspace_id' => $this->workspace->getKey(), 'data' => ['Name' => 'Bob'], 'validation_error' => 'Too short']);

    $url = ($this->props)()['imports']['data'][0]['failedRowsUrl'];

    expect($this->get($url)->assertOk()->streamedContent())->toContain('Bob,"Too short"');
});

it('is a settings page for who may import, reached without a new document', function (): void {
    expect(array_column(array_filter(($this->props)()['menu'], fn (array $link): bool => $link['isActive']), 'url'))->toBe([route('app.import-history', $this->workspace)])
        ->and(new Collection($this->shown['frame']['reactPages'])->contains(fn (string $pattern): bool => preg_match("~{$pattern}~", "{$this->home}/import-history") === 1))->toBeTrue();

    $viewer = User::factory()->create();
    $this->workspace->users()->attach($viewer, ['role' => WorkspaceRole::Viewer->value]);
    $viewer->switchWorkspace($this->workspace);

    $this->actingAs($viewer)->get("{$this->home}/import-history")->assertForbidden();
});
