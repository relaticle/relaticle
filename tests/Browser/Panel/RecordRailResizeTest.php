<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Web\Records\Controllers\RecordPageController;

mutates(RecordPageController::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->company = Company::factory()->recycle([$this->user, $this->workspace])->create();
    $this->person = People::factory()->recycle([$this->user, $this->workspace])->create();
    $this->handle = byRole('separator', 'Resize details panel');
});

function railWidth(): string
{
    return '(() => Math.round(document.querySelector("[role=separator][aria-label=\"Resize details panel\"]").parentElement.getBoundingClientRect().width))()';
}

it('resizes the details rail from its edge, keeps the width across record types, and resets on double click', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->company->getKey()}", 1440, 900)
        ->assertScript(railWidth(), 384)
        ->keys($this->handle, ['ArrowRight', 'ArrowRight'])
        ->assertScript(railWidth(), 416)
        ->assertScript('localStorage.getItem("record-rail-width")', '416')
        ->navigate("/app/{$this->workspace->slug}/people/{$this->person->getKey()}")
        ->assertScript(railWidth(), 416)
        ->drag($this->handle, byRole('button', 'User menu'))
        ->assertScript(railWidth(), 560);

    $page->script('void document.querySelector("[role=separator][aria-label=\"Resize details panel\"]").dispatchEvent(new MouseEvent("dblclick", { bubbles: true }))');

    $page->assertScript(railWidth(), 384)
        ->assertScript('localStorage.getItem("record-rail-width")', null)
        ->assertAttribute($this->handle, 'aria-valuenow', '384')
        ->assertNoJavaScriptErrors();
});

it('keeps the work pane at its minimum width and hides the handle once the rail stacks', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->company->getKey()}", 1280, 900);

    $page->script('void (localStorage.setItem("sidebar-width", "360"), localStorage.setItem("record-rail-width", "560"))');

    $page->refresh()
        ->assertScript('Math.round(document.querySelector("[role=separator][aria-label=\"Resize details panel\"]").parentElement.nextElementSibling.getBoundingClientRect().width)', 576)
        ->assertScript(railWidth(), 344)
        ->assertAttribute($this->handle, 'aria-valuemax', '344')
        ->resize(1100, 900)
        ->assertScript('document.querySelector("[role=separator][aria-label=\"Resize details panel\"]").checkVisibility()', false)
        ->assertNoJavaScriptErrors();
});

it('jumps to the rail bounds with Home and End and ignores a stored width outside them', function (): void {
    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$this->company->getKey()}", 1440, 900);

    $page->script('void localStorage.setItem("record-rail-width", "9999")');

    $page->refresh()
        ->assertScript(railWidth(), 384)
        ->assertAttribute($this->handle, 'aria-valuenow', '384')
        ->keys($this->handle, ['Home'])
        ->assertScript(railWidth(), 320)
        ->keys($this->handle, ['ArrowLeft'])
        ->assertScript(railWidth(), 320)
        ->keys($this->handle, ['End'])
        ->assertScript(railWidth(), 560)
        ->assertScript('localStorage.getItem("record-rail-width")', '560')
        ->assertNoJavaScriptErrors();
});
