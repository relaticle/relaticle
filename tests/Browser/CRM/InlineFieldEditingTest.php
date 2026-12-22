<?php

declare(strict_types=1);

use App\Filament\Components\Infolists\EditableField;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Pest\Browser\Api\AwaitableWebpage;

mutates(EditableField::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
});

function inlineAttribute(object $test, string $code, string $type, array $settings = []): CustomAttribute
{
    return CustomAttribute::factory()->create([
        'tenant_id' => $test->workspace->getKey(),
        'entity_type' => 'opportunity',
        'type' => $type,
        'code' => $code,
        'name' => ucfirst(str_replace('_', ' ', $code)),
        'settings' => $settings,
        'sort_order' => -1,
    ]);
}

function inlineOpportunity(object $test, array $customAttributes = []): Opportunity
{
    return resolve(CurrentWorkspace::class)->within($test->workspace, fn (): Opportunity => Opportunity::factory()
        ->recycle([$test->user, $test->workspace])
        ->create(['custom_attributes' => $customAttributes]));
}

function inlineValue(object $test, Opportunity $opportunity, CustomAttribute $attribute): mixed
{
    return resolve(CurrentWorkspace::class)->within($test->workspace, fn (): mixed => $opportunity->fresh()->load('customAttributeValues.customAttribute')->getCustomAttributeValue($attribute));
}

function opportunityPage(object $test, Opportunity $opportunity, int $width = 1440, int $height = 900): AwaitableWebpage
{
    return visitAs($test->user, "/app/{$test->workspace->slug}/opportunities/{$opportunity->getKey()}", $width, $height);
}

function inlineRow(string $code): string
{
    return "[data-editable-field=\"custom_attributes.{$code}\"]";
}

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

it('edits a text area in a popover and saves it on an outside click', function (): void {
    $notes = inlineAttribute($this, 'notes', 'textarea');
    $opportunity = inlineOpportunity($this);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('notes'));
    waitUntil($page, 'document.activeElement?.matches(".fi-inline-popover textarea") === true');

    $page->type('.fi-inline-popover textarea', 'Renewal in March')->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(".fi-inline-popover") === null && document.querySelector(`%s`).textContent.includes("Renewal in March")', inlineRow('notes')));

    expect(inlineValue($this, $opportunity, $notes))->toBe('Renewal in March');
});

it('adds an email from its own list panel and saves it on an outside click', function (): void {
    $emails = inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com']]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_emails').' .fi-in-entry-label-col');
    $input = sprintf('%s [x-ref=panel] input', inlineRow('contact_emails'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s`) === true', $input));

    $page->type($input, 'second@example.com')->keys($input, 'Enter');
    waitUntil($page, sprintf('document.querySelector(`%s`).textContent.includes("second@example.com")', inlineRow('contact_emails').' [x-ref=panel]'));
    $page->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(`%s [x-ref=panel]`) === null', inlineRow('contact_emails')));

    expect(inlineValue($this, $opportunity, $emails))->toBe(['first@example.com', 'second@example.com']);
});

it('adds a value whose check is still running when the panel closes', function (): void {
    $emails = inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com']]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_emails').' .fi-in-entry-label-col');
    $input = sprintf('%s [x-ref=panel] input', inlineRow('contact_emails'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s`) === true', $input));

    $page->script('(window.fireAction ??= Livewire.fireAction.bind(Livewire), Livewire.fireAction = (...args) => new Promise((resolve) => setTimeout(() => resolve(window.fireAction(...args)), 700)), true)');
    $page->type($input, 'second@example.com')->keys($input, 'Enter');
    $page->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(`%s.fi-inline-editing`) === null', inlineRow('contact_emails')));

    expect(inlineValue($this, $opportunity, $emails))->toBe(['first@example.com', 'second@example.com']);
});

it('closes an unchanged list panel on an outside click without saving', function (): void {
    $emails = inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com']]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_emails').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s [x-ref=panel] input`) === true', inlineRow('contact_emails')));

    $page->script('window.announced = []; new MutationObserver(() => window.announced.push(document.querySelector(".fi-inline-edit-status").textContent)).observe(document.querySelector(".fi-inline-edit-status"), { childList: true, characterData: true, subtree: true })');
    $page->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(`%s [x-ref=panel]`) === null', inlineRow('contact_emails')));

    $page->wait(0.5)->assertScript(sprintf('window.announced.includes(%s)', json_encode(__('filament/record-page.inline_edit.saving'))), false);
    expect(inlineValue($this, $opportunity, $emails))->toBe(['first@example.com']);
});

it('opens another field with one click while a list panel is open', function (): void {
    inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    inlineAttribute($this, 'seat_count', 'number');
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com'], 'seat_count' => 42]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_emails').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s [x-ref=panel] input`) === true', inlineRow('contact_emails')));

    $page->click(inlineRow('seat_count').' .fi-in-entry-label-col', ['force' => true]);
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('seat_count')));

    $page->assertScript(sprintf('document.querySelector(`%s [x-ref=panel]`)', inlineRow('contact_emails')), null);
});

it('moves from a row editor to a list panel in one step on a held click', function (): void {
    inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    inlineAttribute($this, 'seat_count', 'number');
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com'], 'seat_count' => 42]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('seat_count'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('seat_count')));

    $page->script(sprintf('window.settled = false; new MutationObserver(() => { if (! document.querySelector(`%s input`) && ! document.querySelector(`%s.fi-inline-editing`)) { window.settled = true } }).observe(document.body, { subtree: true, childList: true })', inlineRow('seat_count'), inlineRow('contact_emails')));
    $page->click(inlineRow('contact_emails').' .fi-in-entry-label-col', ['delay' => 150]);
    waitUntil($page, sprintf('document.activeElement?.matches(`%s [x-ref=panel] input`) === true', inlineRow('contact_emails')));

    $page->assertScript('window.settled', false)
        ->assertScript(sprintf('document.querySelector(`%s input`)', inlineRow('seat_count')), null);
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

it('keeps the pencil inside the row beside a long email', function (): void {
    inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['bartholomew.maximilian.worthington-smythe@enterprise-holdings-international.example.com']]);
    $row = inlineRow('contact_emails').' .fi-in-entry-content-ctn';

    $page = opportunityPage($this, $opportunity);
    waitUntil($page, sprintf('document.querySelector(`%s .fi-editable-pencil`) !== null', $row));

    $page->assertScript(sprintf('document.querySelector(`%1$s .fi-editable-pencil`).getBoundingClientRect().right <= document.querySelector(`%1$s`).getBoundingClientRect().right', $row), true);
});

it('truncates a long email in its list panel, keeps delete in reach and shows the address on hover', function (): void {
    $long = 'bartholomew.maximilian.worthington-smythe@enterprise-holdings-international.example.com';
    inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com', $long]]);
    $link = sprintf('%s [x-ref=panel] a[href="mailto:%s"]', inlineRow('contact_emails'), $long);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_emails').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.querySelector(`%s`)?.checkVisibility() === true', $link));

    $page->hover($link)->assertScript(sprintf('document.querySelector(`%s`).title', $link), $long);

    $list = sprintf('%s [x-ref=panel] [x-sortable]', inlineRow('contact_emails'));
    $page->assertScript(sprintf('(({ scrollWidth, clientWidth }) => scrollWidth <= clientWidth)(document.querySelector(`%s`))', $list), true)
        ->assertScript(sprintf('document.querySelector(`%s [aria-label^="Delete"]`).getBoundingClientRect().right <= document.querySelector(`%s`).getBoundingClientRect().right', $list, $list), true);
});

it('rejects an invalid email inside its list panel before it is added', function (): void {
    $emails = inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com']]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_emails').' .fi-in-entry-label-col');
    $input = sprintf('%s [x-ref=panel] input', inlineRow('contact_emails'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s`) === true', $input));

    $page->type($input, 'not-an-email')->keys($input, 'Enter');
    waitUntil($page, sprintf('document.querySelector(`%s [role=alert]`)?.checkVisibility() === true', inlineRow('contact_emails')));

    $page->assertScript(sprintf('document.querySelector(`%s`).value', $input), 'not-an-email')
        ->assertScript(sprintf('document.querySelectorAll(`%s [x-ref=panel] [x-sortable-item]`).length', inlineRow('contact_emails')), 1);
    expect(inlineValue($this, $opportunity, $emails))->toBe(['first@example.com']);
});

it('rejects an invalid phone number inside its list panel before it is added', function (): void {
    $phones = inlineAttribute($this, 'contact_phones', 'phone', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_phones' => ['+14155550100']]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_phones').' .fi-in-entry-label-col');
    $input = sprintf('%s input[type=tel]', inlineRow('contact_phones'));
    waitUntil($page, sprintf('document.querySelector(`%s`)?.checkVisibility() === true', $input));

    $page->click($input)->type($input, '454')->keys($input, 'Enter');
    waitUntil($page, sprintf('document.querySelector(`%s [role=alert]`)?.checkVisibility() === true', inlineRow('contact_phones')));

    $page->assertScript(sprintf('document.querySelector(`%s`).value', $input), '454');
    expect(inlineValue($this, $opportunity, $phones))->toBe(['+14155550100']);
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

it('types into a single phone number at once and refuses an invalid one', function (): void {
    $phone = inlineAttribute($this, 'direct_line', 'phone');
    $opportunity = inlineOpportunity($this, ['direct_line' => ['+14155550100']]);
    $input = inlineRow('direct_line').' input[type=tel]';

    $page = opportunityPage($this, $opportunity)->click(inlineRow('direct_line').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s`) === true', $input));

    $page->type($input, '454')->keys($input, 'Enter');
    waitUntil($page, sprintf('document.querySelector(`%s`)?.textContent.includes(%s)', inlineRow('direct_line'), json_encode('valid phone number')));

    expect(inlineValue($this, $opportunity, $phone))->toBe(['+14155550100']);
});

it('adds a phone number left in the add box when the panel closes on an outside click', function (): void {
    $phones = inlineAttribute($this, 'contact_phones', 'phone', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_phones' => ['+14155550100']]);
    $input = sprintf('%s input[type=tel]', inlineRow('contact_phones'));

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_phones').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.querySelector(`%s`)?.checkVisibility() === true', $input));

    $page->click($input)->type($input, '305-555-0132')->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(`%s`) === null', $input));

    $page->click(inlineRow('contact_phones').' .fi-in-entry-label-col')->assertNoJavaScriptErrors();
    expect(inlineValue($this, $opportunity, $phones))->toBe(['+14155550100', '+13055550132']);
});

it('adds a phone number to an empty phone list and saves it on an outside click', function (): void {
    $phones = inlineAttribute($this, 'contact_phones', 'phone', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this);
    $input = sprintf('%s input[type=tel]', inlineRow('contact_phones'));

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_phones').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.querySelector(`%s`)?.checkVisibility() === true', $input));

    $page->click($input)->type($input, '305-555-0132')->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(`%s`) === null', $input));

    expect(inlineValue($this, $opportunity, $phones))->toBe(['+13055550132']);
});

it('keeps an invalid phone number left in the add box open with its error on an outside click', function (): void {
    $phones = inlineAttribute($this, 'contact_phones', 'phone', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_phones' => ['+14155550100']]);
    $input = sprintf('%s input[type=tel]', inlineRow('contact_phones'));

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_phones').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.querySelector(`%s`)?.checkVisibility() === true', $input));

    $page->click($input)->type($input, '454')->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(`%s [role=alert]`)?.checkVisibility() === true', inlineRow('contact_phones')));

    $page->assertScript(sprintf('document.querySelector(`%s`).value', $input), '454');
    expect(inlineValue($this, $opportunity, $phones))->toBe(['+14155550100']);
});

it('adds an email left in the add box when the panel closes on an outside click', function (): void {
    $emails = inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com']]);
    $input = sprintf('%s [x-ref=panel] input', inlineRow('contact_emails'));

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_emails').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s`) === true', $input));

    $page->type($input, 'second@example.com')->script('document.querySelector(".fi-inline-popover-backdrop").click()');
    waitUntil($page, sprintf('document.querySelector(`%s`) === null', $input));

    expect(inlineValue($this, $opportunity, $emails))->toBe(['first@example.com', 'second@example.com']);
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

it('fits the in-place editor on a phone', function (): void {
    $pick = inlineAttribute($this, 'stage_pick', 'select', ['enable_option_colors' => true]);
    $pick->options()->create(['tenant_id' => $this->workspace->getKey(), 'name' => 'Alpha', 'sort_order' => 1]);
    $opportunity = inlineOpportunity($this);

    $page = opportunityPage($this, $opportunity, 390, 844)->click(inlineRow('stage_pick'));
    waitUntil($page, sprintf('document.querySelector(`%s .fi-dropdown-panel`)?.checkVisibility() === true', inlineRow('stage_pick')));

    $bounds = $page->script(sprintf('(() => { const box = document.querySelector(`%s .fi-dropdown-panel`).getBoundingClientRect(); return box.left >= 0 && box.right <= window.innerWidth; })()', inlineRow('stage_pick')));

    expect($bounds)->toBeTrue()
        ->and($page->script('document.documentElement.scrollWidth <= document.documentElement.clientWidth'))->toBeTrue();
});
