<?php

declare(strict_types=1);

use App\Models\People;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Http\Controllers\ImportController;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;

mutates(ImportController::class);
pest()->group('webkit');

const REACT_IMPORT_NEXT = '[data-slot=import-nav] button:last-child';

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->csv = storage_path('framework/testing/'.uniqid('import-', true).'.csv');
    File::ensureDirectoryExists(dirname($this->csv));
    File::put($this->csv, "Full Name,Address\nAda,ada@acme.test\nBob,bob\nCyd,cyd@acme.test\n");
});

afterEach(function (): void {
    File::delete($this->csv);
    Import::query()->pluck('id')->each(ImportStore::delete(...));
});

it('takes a file from the upload to the records on a phone and on a wide screen, without a new document', function (): void {
    $list = "/app/{$this->workspace->slug}/people";
    $fitsAPhone = 'document.documentElement.scrollWidth <= innerWidth && document.querySelector("[data-slot=import-nav] button:last-child").offsetHeight >= 44';
    $names = '[...document.querySelectorAll("[data-slot=import-value] input")].map((input) => input.value)';

    Import::factory()->count(25)->create(['user_id' => $this->user->getKey(), 'workspace_id' => $this->workspace->getKey(), 'status' => ImportStatus::Completed]);

    $page = visitAs($this->user, "{$list}/import", 320, 640)
        ->assertPresent('[data-step=upload]')
        ->assertScript($fitsAPhone);
    $page->script('window.isSameDocument = true');

    $page->attach('[data-step=upload] input[type=file]', $this->csv)
        ->assertSeeIn('[data-slot=import-file]', 'Full Name')
        ->click(REACT_IMPORT_NEXT)
        ->assertCount('[data-step=mapping] [data-slot=import-column]', 2)
        ->assertScript($fitsAPhone)
        ->resize(1440, 900)
        ->click(byRole('button', 'Clear mapping'))
        ->assertSee('Required: Name')
        ->assertDisabled(REACT_IMPORT_NEXT)
        ->click('[data-slot=import-column]:nth-child(1) [aria-haspopup=dialog]')
        ->click('[role=option]:has-text("Name *")')
        ->assertDontSee('Required: Name')
        ->click('[data-slot=import-column]:nth-child(2) [aria-haspopup=dialog]')
        ->fill(byRole('searchbox', 'Search attributes'), 'email')
        ->click('[role=option]:has-text("Emails")')
        ->click(REACT_IMPORT_NEXT)
        ->assertCount('[data-step=review] [data-slot=import-value]', 3)
        ->click('[data-slot=import-review-column]:has-text("Emails")')
        ->click('button:has-text("Needs Review (1)")')
        ->assertCount('[data-slot=import-value]', 1)
        ->click('[data-slot=import-value] [aria-label="Skip this value"]')
        ->assertSee('Skipped (1)')
        ->click('[data-slot=import-review-column]:has-text("Full Name")')
        ->assertScript($names, ['Ada', 'Bob', 'Cyd'])
        ->resize(320, 640)
        ->assertScript($fitsAPhone);
    $page->script('(() => { const real = window.fetch; window.fetch = async (...sent) => { if (sent[1]?.method === "PUT") { window.fetch = real; await new Promise((resolve) => setTimeout(resolve, 700)); return new Response("{}", { status: 500 }); } return real(...sent); }; })()');

    // A value that could not be saved holds the page back once.
    $page->fill(byRole('textbox', 'Bob'), 'Lost')
        ->click(REACT_IMPORT_NEXT)
        ->assertEnabled(REACT_IMPORT_NEXT)
        ->assertScript($names, ['Ada', 'Bob', 'Cyd'])
        ->assertPresent('[data-step=review]')
        ->fill(byRole('textbox', 'Bob'), 'Robert')
        ->click(REACT_IMPORT_NEXT)
        ->assertSeeIn('[data-step=preview]', 'Robert')
        ->assertScript($fitsAPhone)
        ->click(REACT_IMPORT_NEXT)
        ->click(byRole('button', 'Start import'))
        ->assertSee('Import Complete')
        ->assertScript('window.isSameDocument', true)
        ->refresh()
        ->assertSee('Import Complete')
        ->navigate("/app/{$this->workspace->slug}/import-history")
        ->assertSeeIn('[data-slot=import-history]', basename($this->csv))
        ->assertSee('Showing 1 to 25 of 26 results')
        ->click(byRole('button', 'Next'))
        ->assertCount('[data-slot=past-import]', 1)
        ->assertNoJavaScriptErrors();

    expect(People::query()->orderBy('name')->pluck('name')->all())->toBe(['Ada', 'Cyd', 'Robert']);
});
