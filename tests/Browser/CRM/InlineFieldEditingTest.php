<?php

declare(strict_types=1);

use App\Filament\Components\Infolists\EditableField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Relaticle\CustomAttributes\Enums\RelationshipCardinality;
use Tests\Helpers\RecordFieldFixture;

mutates(EditableField::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
});

it('edits a text attribute in place with Enter', function (): void {
    $code = inlineAttribute($this, 'deal_code', 'text');
    $opportunity = inlineOpportunity($this, ['deal_code' => 'OLD-001']);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('deal_code'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('deal_code')));

    $page->type(inlineRow('deal_code').' input', 'NEW-002')->keys(inlineRow('deal_code').' input', 'Enter');
    waitUntil($page, sprintf('document.querySelector(`%1$s input`) === null && document.querySelector(`%1$s`).textContent.includes("NEW-002") && document.activeElement?.matches(`%1$s`) === true', inlineRow('deal_code')));

    $page->assertNoJavaScriptErrors();
    expect(inlineValue($this, $opportunity, $code))->toBe('NEW-002');
});

it('keeps the typed value when a save fails and saves it on Retry', function (): void {
    $code = inlineAttribute($this, 'deal_code', 'text');
    $opportunity = inlineOpportunity($this, ['deal_code' => 'OLD-001']);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('deal_code'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('deal_code')));

    $page->script('window.__fetch = window.fetch; window.fetch = (...args) => String(args[0]).includes("/update") ? Promise.reject(new TypeError("offline")) : window.__fetch(...args)');
    $page->type(inlineRow('deal_code').' input', 'NEW-002')->keys(inlineRow('deal_code').' input', 'Enter');
    waitUntil($page, sprintf('document.querySelector(`%s .fi-inline-edit-failed`)?.checkVisibility() === true', inlineRow('deal_code')));

    $page->assertScript(sprintf('document.querySelector(`%s input`).value', inlineRow('deal_code')), 'NEW-002');
    expect(inlineValue($this, $opportunity, $code))->toBe('OLD-001');

    $page->script('window.fetch = window.__fetch');
    $page->click(inlineRow('deal_code').' .fi-inline-edit-failed button');
    waitUntil($page, sprintf('document.querySelector(`%1$s input`) === null && document.querySelector(`%1$s`).textContent.includes("NEW-002")', inlineRow('deal_code')));

    expect(inlineValue($this, $opportunity, $code))->toBe('NEW-002');
});

it('opens the editor from the keyboard with focus on the control', function (): void {
    $pick = inlineAttribute($this, 'stage_pick', 'select');
    $first = $pick->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => 'Alpha', 'sort_order' => 1]);
    $pick->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => 'Beta', 'sort_order' => 2]);
    $opportunity = inlineOpportunity($this, ['stage_pick' => $first->getKey()]);

    $page = opportunityPage($this, $opportunity);
    $page->script(sprintf('document.querySelector(`%s`).focus()', inlineRow('stage_pick')));
    $page->keys(inlineRow('stage_pick'), 'Enter');

    waitUntil($page, sprintf('document.activeElement?.matches(`%s select`) === true', inlineRow('stage_pick')));
});

it('saves a text attribute when focus leaves it, without pulling focus back', function (): void {
    $code = inlineAttribute($this, 'deal_code', 'text');
    $opportunity = inlineOpportunity($this, ['deal_code' => 'OLD-001']);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('deal_code'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('deal_code')));

    $page->type(inlineRow('deal_code').' input', 'BLUR-003')->keys(inlineRow('deal_code').' input', 'Tab');
    waitUntil($page, sprintf('document.querySelector(`%1$s input`) === null && document.querySelector(`%1$s`).textContent.includes("BLUR-003")', inlineRow('deal_code')));

    $page->wait(0.5)->assertScript(sprintf('document.activeElement?.matches(`%s`) === true', inlineRow('deal_code')), false);
    expect(inlineValue($this, $opportunity, $code))->toBe('BLUR-003');
});

it('opens a toggle from a yes or no value and saves it on a flip', function (): void {
    $hot = inlineAttribute($this, 'is_hot', 'toggle');
    $opportunity = inlineOpportunity($this, ['is_hot' => false]);
    $toggle = inlineRow('is_hot').' [role="switch"]';

    $page = opportunityPage($this, $opportunity)->assertScript(sprintf('document.querySelector(`%s`) === null', $toggle), true);
    $page->click(inlineRow('is_hot'));
    waitUntil($page, sprintf('document.activeElement === document.querySelector(`%s`)', $toggle));

    $page->click($toggle);
    waitUntil($page, sprintf('document.querySelector(`%s`) === null', $toggle));
    expect(inlineValue($this, $opportunity, $hot))->toBeTrue();
});

it('opens the calendar at once and saves a date when a day is picked', function (): void {
    $closes = inlineAttribute($this, 'closes_on', 'date');
    $opportunity = inlineOpportunity($this, ['closes_on' => '2026-03-04']);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('closes_on'));

    waitUntil($page, sprintf('document.querySelector(`%s .fi-fo-date-time-picker-panel`)?.checkVisibility() === true', inlineRow('closes_on')));
    $page->script(sprintf('[...document.querySelectorAll(`%s .fi-fo-date-time-picker-calendar-day`)].find((day) => day.textContent.trim() === "15").click()', inlineRow('closes_on')));

    waitUntil($page, sprintf('document.querySelector(`%s .fi-fo-date-time-picker-trigger`) === null', inlineRow('closes_on')));
    expect(inlineValue($this, $opportunity, $closes)->toDateString())->toBe('2026-03-15');
});

it('cancels with Escape and restores the value', function (): void {
    $code = inlineAttribute($this, 'deal_code', 'text');
    $opportunity = inlineOpportunity($this, ['deal_code' => 'OLD-001']);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('deal_code'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('deal_code')));

    $page->type(inlineRow('deal_code').' input', 'MINE')->keys(inlineRow('deal_code').' input', 'Escape');
    waitUntil($page, sprintf('document.querySelector(`%1$s input`) === null && document.querySelector(`%1$s`).textContent.includes("OLD-001")', inlineRow('deal_code')));

    expect(inlineValue($this, $opportunity, $code))->toBe('OLD-001');
});

it('saves a select on pick', function (): void {
    $pick = inlineAttribute($this, 'stage_pick', 'select');
    $first = $pick->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => 'Alpha', 'sort_order' => 1]);
    $second = $pick->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => 'Beta', 'sort_order' => 2]);
    $opportunity = inlineOpportunity($this, ['stage_pick' => $first->getKey()]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('stage_pick'));
    waitUntil($page, sprintf('document.querySelector(`%s select`) !== null', inlineRow('stage_pick')));

    $page->select(inlineRow('stage_pick').' select', 'Beta');
    waitUntil($page, sprintf('document.querySelector(`%1$s select`) === null && document.querySelector(`%1$s`).textContent.includes("Beta")', inlineRow('stage_pick')));

    expect(inlineValue($this, $opportunity, $pick))->toBe($second->getKey());
});

it('closes an open date picker on an outside click and keeps the value', function (): void {
    $closes = inlineAttribute($this, 'closes_on', 'date');
    $opportunity = inlineOpportunity($this, ['closes_on' => '2026-03-04']);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('closes_on'));

    waitUntil($page, sprintf('document.querySelector(`%s .fi-fo-date-time-picker-panel`)?.checkVisibility() === true', inlineRow('closes_on')));
    $page->click('Highlights');

    waitUntil($page, sprintf('document.querySelector(`%s .fi-fo-date-time-picker-trigger`) === null', inlineRow('closes_on')));
    expect(inlineValue($this, $opportunity, $closes)->toDateString())->toBe('2026-03-04');
});

it('keeps the editor open on a validation error', function (): void {
    $code = inlineAttribute($this, 'deal_code', 'text', ['unique_per_entity_type' => true]);
    inlineOpportunity($this, ['deal_code' => 'TAKEN']);
    $opportunity = inlineOpportunity($this, ['deal_code' => 'OLD-001']);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('deal_code'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('deal_code')));

    $page->type(inlineRow('deal_code').' input', 'TAKEN')->keys(inlineRow('deal_code').' input', 'Enter');
    waitUntil($page, sprintf('document.querySelector(`%s .fi-fo-field-wrp-error-message`)?.checkVisibility() === true', inlineRow('deal_code')));

    expect($page->script(sprintf('document.querySelector(`%s input`).value', inlineRow('deal_code'))))->toBe('TAKEN')
        ->and(inlineValue($this, $opportunity, $code))->toBe('OLD-001');
});

it('saves the stage from the stage bar', function (): void {
    $stage = CustomAttribute::query()->withoutGlobalScopes()->where('tenant_id', $this->workspace->getKey())->where('entity_type', 'opportunity')->where('code', 'stage')->firstOrFail();
    [$first, $second] = $stage->options()->withoutGlobalScopes()->orderBy('sort_order')->get()->all();
    $opportunity = inlineOpportunity($this, ['stage' => $first->getKey()]);

    $page = opportunityPage($this, $opportunity);
    $page->script('document.querySelectorAll(".fi-record-stage-button")[1].click()');
    waitUntil($page, sprintf('document.querySelector(".fi-record-stage-name")?.textContent.trim() === %s', json_encode($second->name)));

    expect(inlineValue($this, $opportunity, $stage))->toBe($second->getKey());
});

it('shows a check in place of the pencil after a popover saves on an outside click', function (): void {
    $notes = inlineAttribute($this, 'notes', 'textarea');
    $opportunity = inlineOpportunity($this, ['notes' => 'Old']);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('notes'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s textarea`) === true', inlineRow('notes')));

    $page->type(inlineRow('notes').' textarea', 'From the popover');
    $page->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(`%1$s .fi-editable-saved`)?.checkVisibility() === true && document.querySelector(`%1$s .fi-editable-pencil`).checkVisibility() === false', inlineRow('notes')));
    waitUntil($page, sprintf('document.querySelector(`%1$s .fi-editable-saved`).checkVisibility() === false', inlineRow('notes')));

    expect(inlineValue($this, $opportunity, $notes))->toBe('From the popover');
});

it('closes an unchanged text area on an outside click without saving', function (): void {
    inlineAttribute($this, 'notes', 'textarea');
    $opportunity = inlineOpportunity($this, ['notes' => 'Old']);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('notes'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s textarea`) === true', inlineRow('notes')));

    $page->script('window.announced = []; new MutationObserver(() => window.announced.push(document.querySelector(".fi-inline-edit-status").textContent)).observe(document.querySelector(".fi-inline-edit-status"), { childList: true, characterData: true, subtree: true })');
    $page->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(`%s textarea`) === null', inlineRow('notes')));

    $page->assertScript(sprintf('window.announced.includes(%s)', json_encode(__('filament/record-page.inline_edit.saving'))), false);
});

it('shows the tags that fit on one line and folds the rest into a more count', function (): void {
    inlineAttribute($this, 'themes', 'tags-input');
    $opportunity = inlineOpportunity($this, ['themes' => ['renewal', 'partner', 'inbound', 'network']]);

    $page = opportunityPage($this, $opportunity);
    $visible = sprintf('[...document.querySelectorAll(`%s .fi-badge`)].filter((badge) => badge.checkVisibility()).length', inlineRow('themes'));
    $more = sprintf('document.querySelector(`%s [x-ref=more]`)', inlineRow('themes'));

    waitUntil($page, $more.'.checkVisibility({ visibilityProperty: true }) === true');
    $page->assertScript($visible.' < 4', true)
        ->assertScript($visible.' + parseInt('.$more.'.textContent)', 4);

    $page->script('document.documentElement.style.setProperty("--record-rail-width", "900px")');
    waitUntil($page, $visible.' === 4');

    $page->assertScript($more.'.checkVisibility({ visibilityProperty: true })', false);
});

it('keeps folding a long list into a more count after another field saves', function (): void {
    inlineAttribute($this, 'themes', 'tags-input');
    inlineAttribute($this, 'deal_code', 'text');
    $opportunity = inlineOpportunity($this, ['themes' => ['renewal', 'partner', 'inbound', 'network'], 'deal_code' => 'OLD-001']);

    $page = opportunityPage($this, $opportunity);
    $visible = sprintf('[...document.querySelectorAll(`%s .fi-badge`)].filter((badge) => badge.checkVisibility()).length', inlineRow('themes'));
    $more = sprintf('document.querySelector(`%s [x-ref=more]`)', inlineRow('themes'));
    waitUntil($page, $more.'.checkVisibility({ visibilityProperty: true }) === true');

    $page->click(inlineRow('deal_code'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('deal_code')));
    $page->type(inlineRow('deal_code').' input', 'NEW-002')->keys(inlineRow('deal_code').' input', 'Enter');
    waitUntil($page, sprintf('document.querySelector(`%1$s input`) === null && document.querySelector(`%1$s`).textContent.includes("NEW-002")', inlineRow('deal_code')));

    $page->wait(0.3)
        ->assertScript($visible.' < 4', true)
        ->assertScript($visible.' + parseInt('.$more.'.textContent)', 4);
});

it('opens a multi-select and a checkbox list in place as one searchable list of checks', function (): void {
    $sectors = inlineAttribute($this, 'sectors', 'multi-select');
    $channels = inlineAttribute($this, 'channels', 'checkbox-list');
    foreach ([$sectors, $channels] as $attribute) {
        foreach (['Alpha', 'Beta', 'Gamma'] as $index => $name) {
            $attribute->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => $name, 'sort_order' => $index]);
        }
    }
    $opportunity = inlineOpportunity($this);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('sectors').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s .fi-fo-checkbox-list-search-input-wrp input`) === true', inlineRow('sectors')));
    $page->assertScript(sprintf('document.querySelectorAll(`%s input[type=checkbox]`).length', inlineRow('sectors')), 3)
        ->assertScript(sprintf('document.querySelector(`%s .fi-select-input`)', inlineRow('sectors')), null);

    $page->keys(inlineRow('sectors').' .fi-fo-checkbox-list-search-input-wrp input', 'Escape');
    waitUntil($page, sprintf('document.querySelector(`%s.fi-inline-editing`) === null', inlineRow('sectors')));

    $page->click(inlineRow('channels').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s .fi-fo-checkbox-list-search-input-wrp input`) === true', inlineRow('channels')));
    $page->assertScript(sprintf('document.querySelectorAll(`%s input[type=checkbox]`).length', inlineRow('channels')), 3);
});

it('opens a relationship picker in place as its search panel with the chosen records first', function (): void {
    RecordFieldFixture::record($this->workspace, 'opportunity', 'people', 'stakeholders', RelationshipCardinality::ManyToMany);
    $people = People::factory()->count(3)->recycle([$this->user, $this->workspace])->create();
    $opportunity = inlineOpportunity($this, ['stakeholders' => [$people[1]->getKey()]]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('stakeholders').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s [x-ref=searchInput]`) === true', inlineRow('stakeholders')));

    $page->assertScript(sprintf('document.querySelector(`%s .fi-linked-records-field`)', inlineRow('stakeholders')), null)
        ->assertScript(sprintf('document.querySelector(`%s [role=option]`)?.getAttribute("aria-selected")', inlineRow('stakeholders')), 'true');
});

it('names the highlighted record to a screen reader in an in-place relationship picker', function (): void {
    RecordFieldFixture::record($this->workspace, 'opportunity', 'people', 'stakeholders', RelationshipCardinality::ManyToMany);
    People::factory()->count(3)->recycle([$this->user, $this->workspace])->create();
    $opportunity = inlineOpportunity($this);
    $search = inlineRow('stakeholders').' [x-ref=searchInput]';

    $page = opportunityPage($this, $opportunity)->click(inlineRow('stakeholders').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s`) === true', $search));

    $page->keys($search, 'ArrowDown');

    waitUntil($page, sprintf('document.getElementById(document.querySelector(`%s`).getAttribute("aria-activedescendant"))?.getAttribute("role") === "option"', $search));
});

it('closes an in-place relationship picker with Escape from its search box', function (): void {
    RecordFieldFixture::record($this->workspace, 'opportunity', 'people', 'stakeholders', RelationshipCardinality::ManyToMany);
    People::factory()->count(3)->recycle([$this->user, $this->workspace])->create();
    $opportunity = inlineOpportunity($this);
    $search = inlineRow('stakeholders').' [x-ref=searchInput]';

    $page = opportunityPage($this, $opportunity)->click(inlineRow('stakeholders').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s`) === true', $search));

    $page->keys($search, 'Escape');
    waitUntil($page, sprintf('document.querySelector(`%s.fi-inline-editing`) === null', inlineRow('stakeholders')));
});

it('names every picker option in full on hover', function (): void {
    RecordFieldFixture::record($this->workspace, 'opportunity', 'people', 'stakeholders', RelationshipCardinality::ManyToMany);
    $long = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bartholomew Maximilian Worthington-Smythe of Enterprise Holdings International']);
    $opportunity = inlineOpportunity($this, ['stakeholders' => [$long->getKey()]]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('stakeholders').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s [x-ref=searchInput]`) === true', inlineRow('stakeholders')));

    $page->assertScript(sprintf('document.querySelector(`%s [role=option] span[title]`).title', inlineRow('stakeholders')), $long->name);
});

it('names every point of contact option in full on hover', function (): void {
    $long = People::factory()->recycle([$this->user, $this->workspace])->create(['name' => 'Bartholomew Maximilian Worthington-Smythe of Enterprise Holdings International']);
    $opportunity = inlineOpportunity($this);
    $row = '[data-editable-field="contact.name"]';

    $page = opportunityPage($this, $opportunity)->click($row.' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.querySelector(`%s [role=option]`) !== null', $row));

    $page->assertScript(sprintf('[...document.querySelectorAll(`%s [role=option] span[title]`)].map((span) => span.title).includes(%s)', $row, json_encode($long->name)), true);
});

it('edits a text area in a popover and saves it on an outside click', function (): void {
    $notes = inlineAttribute($this, 'notes', 'textarea');
    $opportunity = inlineOpportunity($this);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('notes'));
    waitUntil($page, 'document.activeElement?.matches(".fi-inline-popover textarea") === true');

    $page->type('.fi-inline-popover textarea', 'Renewal in March')->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(".fi-inline-popover") === null && document.querySelector(`%s`).textContent.includes("Renewal in March")', inlineRow('notes')));

    expect(inlineValue($this, $opportunity, $notes))->toBe('Renewal in March');
});

it('closes an unchanged number on an outside click without saving', function (): void {
    $seats = inlineAttribute($this, 'seat_count', 'number');
    $opportunity = inlineOpportunity($this, ['seat_count' => 42]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('seat_count'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('seat_count')));

    $page->script('window.announced = []; new MutationObserver(() => window.announced.push(document.querySelector(".fi-inline-edit-status").textContent)).observe(document.querySelector(".fi-inline-edit-status"), { childList: true, characterData: true, subtree: true })');
    $page->click('Highlights');
    waitUntil($page, sprintf('document.querySelector(`%s input`) === null', inlineRow('seat_count')));

    $page->wait(0.5)->assertScript(sprintf('window.announced.includes(%s)', json_encode(__('filament/record-page.inline_edit.saving'))), false);
    expect(inlineValue($this, $opportunity, $seats))->toBe(42);
});

it('puts the cursor in a tags field as soon as its popover opens', function (): void {
    inlineAttribute($this, 'labels', 'tags-input');
    $opportunity = inlineOpportunity($this, ['labels' => ['renewal']]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('labels'));

    waitUntil($page, 'document.activeElement?.matches(".fi-inline-popover input") === true');
});

it('shows long text on one line and expands it in place without opening the editor', function (): void {
    inlineAttribute($this, 'summary', 'textarea');
    inlineAttribute($this, 'deal_code', 'text');
    $opportunity = inlineOpportunity($this, ['summary' => str_repeat('A long summary that wraps across the narrow details rail. ', 4), 'deal_code' => 'D-1']);
    $expand = inlineRow('summary').' .fi-editable-expand';
    $height = sprintf('document.querySelector(`%s`).getBoundingClientRect().height', inlineRow('summary'));

    $page = opportunityPage($this, $opportunity);
    waitUntil($page, sprintf('document.querySelector(`%s`)?.style.display !== "none"', $expand));

    $page->assertScript(sprintf('document.querySelector(`%s .fi-editable-expand`).style.display', inlineRow('deal_code')), 'none')
        ->assertScript("{$height} <= 24", true);

    $page->click($expand);
    waitUntil($page, "{$height} > 40");

    $page->assertScript(sprintf('document.querySelector(`%s`).getAttribute("aria-expanded")', $expand), 'true')
        ->assertScript(sprintf('document.querySelector(`%s`).classList.contains("fi-inline-editing")', inlineRow('summary')), false);
});

it('offers to expand long text that sits behind View all once the rail shows it', function (): void {
    foreach (range(1, 8) as $number) {
        inlineAttribute($this, "filler_{$number}", 'text');
    }

    inlineAttribute($this, 'summary', 'textarea')->update(['sort_order' => 100]);
    $opportunity = inlineOpportunity($this, ['summary' => str_repeat('A long summary that wraps across the narrow details rail. ', 4)]);
    $expand = inlineRow('summary').' .fi-editable-expand';

    $page = opportunityPage($this, $opportunity);
    waitUntil($page, sprintf('document.querySelector(`%s`)?.closest("[x-show=showAllDetails]") !== null', inlineRow('summary')));

    $page->click('.fi-record-details-toggle');
    waitUntil($page, sprintf('document.querySelector(`%s`)?.style.display !== "none"', $expand));

    $page->click($expand);
    waitUntil($page, sprintf('document.querySelector(`%s`).getBoundingClientRect().height > 40', inlineRow('summary')));
    $page->assertNoJavaScriptErrors();
});

it('shows rich text on one line and expands it in place without opening its editor', function (): void {
    inlineAttribute($this, 'brief', 'rich-editor');
    $opportunity = inlineOpportunity($this, ['brief' => '<p>First paragraph of the brief with <strong>bold</strong> text.</p><ul><li>One point</li><li>Another point</li></ul><p>Closing paragraph.</p>']);
    $expand = inlineRow('brief').' .fi-editable-expand';
    $height = sprintf('document.querySelector(`%s`).getBoundingClientRect().height', inlineRow('brief'));

    $page = opportunityPage($this, $opportunity);
    waitUntil($page, sprintf('document.querySelector(`%s`)?.style.display !== "none"', $expand));

    $page->assertScript("{$height} <= 24", true);

    $page->click($expand);
    waitUntil($page, "{$height} > 60");

    $page->assertScript(sprintf('document.querySelector(`%s`).getAttribute("aria-expanded")', $expand), 'true')
        ->assertScript('document.querySelector(".fi-modal.fi-modal-open") === null', true)
        ->assertNoJavaScriptErrors();
});

it('opens a text area editor on its row after the text was expanded', function (): void {
    inlineAttribute($this, 'summary', 'textarea');
    $opportunity = inlineOpportunity($this, ['summary' => str_repeat('A long summary that wraps across the narrow details rail. ', 6)]);
    $row = inlineRow('summary');

    $page = opportunityPage($this, $opportunity);
    waitUntil($page, sprintf('document.querySelector(`%s .fi-editable-expand`)?.style.display !== "none"', $row));
    $page->click("{$row} .fi-editable-expand");
    waitUntil($page, sprintf('document.querySelector(`%s`).getBoundingClientRect().height > 60', $row));

    $page->click("{$row} .fi-in-entry-label-col");
    waitUntil($page, 'document.querySelector(".fi-inline-popover textarea") !== null');

    $page->assertScript('document.querySelector(".fi-inline-popover textarea").rows', 6)
        ->assertScript(sprintf('Math.abs(document.querySelector(".fi-inline-popover").getBoundingClientRect().top - document.querySelector(`%s`).getBoundingClientRect().top) < 16', $row), true);
});

it('keeps a link inside an editable value navigating instead of opening the editor', function (): void {
    $company = resolve(CurrentWorkspace::class)->within($this->workspace, fn (): Company => Company::factory()
        ->recycle([$this->user, $this->workspace])
        ->create(['custom_attributes' => ['linkedin' => ['https://www.linkedin.com/company/northwind']]]));

    $page = visitAs($this->user, "/app/{$this->workspace->slug}/companies/{$company->getKey()}", 1440, 900);
    $link = '#record-details '.inlineRow('linkedin').' a';
    $page->script("document.querySelector(`{$link}`).addEventListener('click', (event) => { event.preventDefault(); window.linkClicked = true })");
    $page->click($link);

    $page->wait(1.2)->assertScript('window.linkClicked === true && document.querySelector(".fi-inline-edit-modal")?.checkVisibility() !== true && document.querySelector(`[data-editable-field="custom_attributes.linkedin"] input`) === null', true);
});

it('floats an in-place select list over the scrolling details panel', function (): void {
    $opportunity = inlineOpportunity($this);

    $page = opportunityPage($this, $opportunity, 1280, 620)->click('#record-details [data-editable-field="contact.name"] .fi-in-entry-label-col');
    $panel = '#record-details [data-editable-field="contact.name"] .fi-dropdown-panel';
    waitUntil($page, sprintf('document.querySelector(`%s`)?.checkVisibility() === true', $panel));

    $page->assertScript(sprintf('document.querySelector(`%s`).style.position', $panel), 'fixed');
});

it('clears a linked record in place without following its link', function (): void {
    $opportunity = inlineOpportunity($this);
    $person = resolve(CurrentWorkspace::class)->within($this->workspace, fn (): People => People::factory()->recycle([$this->user, $this->workspace])->create());
    $opportunity->update(['contact_id' => $person->getKey()]);
    $row = '#record-details [data-editable-field="contact.name"]';

    $page = opportunityPage($this, $opportunity)->click("{$row} .fi-in-entry-label-col");
    waitUntil($page, sprintf('document.querySelector(`%s .fi-select-input-value-remove-btn`) !== null', $row));

    $page->click("{$row} .fi-select-input-value-remove-btn");
    waitUntil($page, sprintf('document.querySelector(`%s .fi-select-input-btn`) === null', $row));

    $page->wait(1.2)->assertPathIs("/app/{$this->workspace->slug}/opportunities/{$opportunity->getKey()}");
    expect($opportunity->fresh()->contact_id)->toBeNull();
});
