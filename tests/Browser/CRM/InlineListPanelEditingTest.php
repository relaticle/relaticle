<?php

declare(strict_types=1);

use App\Filament\Components\Infolists\EditableField;
use App\Models\User;

mutates(EditableField::class);

beforeEach(function (): void {
    $this->withVite();

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->ownedWorkspaces()->first();
});

it('shows the list values that fit on one line and folds the rest into a more count that follows the rail width', function (): void {
    inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['ann@x.io', 'bob@x.io', 'cid@x.io']]);

    $page = opportunityPage($this, $opportunity);
    $visible = sprintf('[...document.querySelectorAll(`%s a[href^=mailto]`)].filter((a) => a.checkVisibility()).length', inlineRow('contact_emails'));
    $more = sprintf('document.querySelector(`%s [x-ref=more]`)', inlineRow('contact_emails'));

    waitUntil($page, $more.'.checkVisibility({ visibilityProperty: true }) === true');
    $page->assertScript($visible.' < 3', true)
        ->assertScript($visible.' + parseInt('.$more.'.textContent)', 3);

    $page->script('document.documentElement.style.setProperty("--record-rail-width", "900px")');
    waitUntil($page, $visible.' === 3');

    $page->assertScript($more.'.checkVisibility({ visibilityProperty: true })', false)
        ->assertScript(sprintf('document.querySelector(`%s.fi-inline-editing`)', inlineRow('contact_emails')), null);
});

it('opens a list in place as one panel with the values above the add box', function (): void {
    inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com', 'second@example.com']]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('contact_emails').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s [x-ref=panel] input`) === true', inlineRow('contact_emails')));

    $page->assertScript(sprintf('document.querySelector(`%s [x-ref=trigger]`)', inlineRow('contact_emails')), null)
        ->assertScript(sprintf('document.querySelector(`%s .fi-inline-popover [x-ref=panel]`) !== null', inlineRow('contact_emails')), true)
        ->assertScript(sprintf('document.activeElement.getBoundingClientRect().top >= [...document.querySelectorAll(`%s [x-ref=panel] a[href^=mailto]`)].pop().getBoundingClientRect().bottom', inlineRow('contact_emails')), true);

    $page->keys(inlineRow('contact_emails').' [x-ref=panel] input', 'Escape');
    waitUntil($page, sprintf('document.querySelector(`%s.fi-inline-editing`) === null', inlineRow('contact_emails')));
});

it('draws an empty list add box at the text editor size, on the value edge', function (): void {
    inlineAttribute($this, 'deal_code', 'text');
    inlineAttribute($this, 'websites', 'link', ['allow_multiple' => true, 'max_values' => 5]);
    $opportunity = inlineOpportunity($this);
    $box = 'JSON.stringify((({ left, width, height }) => [Math.round(left), Math.round(width), Math.round(height)])(document.querySelector(`%s`).getBoundingClientRect()))';

    $page = opportunityPage($this, $opportunity)->click(inlineRow('deal_code').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('deal_code')));
    $text = $page->script(sprintf($box, inlineRow('deal_code').' .fi-input-wrp'));

    $page->keys(inlineRow('deal_code').' input', 'Escape');
    waitUntil($page, sprintf('document.querySelector(`%s.fi-inline-editing`) === null', inlineRow('deal_code')));
    $page->click(inlineRow('websites').' .fi-in-entry-label-col');
    waitUntil($page, sprintf('document.activeElement?.matches(`%s [x-ref=panel] input`) === true', inlineRow('websites')));

    expect($page->script(sprintf($box, '.fi-inline-popover')))->toBe($text);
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

it('saves a changed row value when another field is clicked', function (): void {
    inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    $seats = inlineAttribute($this, 'seat_count', 'number');
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first@example.com'], 'seat_count' => 42]);

    $page = opportunityPage($this, $opportunity)->click(inlineRow('seat_count'));
    waitUntil($page, sprintf('document.activeElement?.matches(`%s input`) === true', inlineRow('seat_count')));

    $page->type(inlineRow('seat_count').' input', '7')->click(inlineRow('contact_emails').' .fi-in-entry-label-col', ['delay' => 150]);
    waitUntil($page, sprintf('document.activeElement?.matches(`%s [x-ref=panel] input`) === true', inlineRow('contact_emails')));

    expect(inlineValue($this, $opportunity, $seats))->toBe(7);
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

it('only shows the details on a phone, upright or on its side, and edits them in the full form', function (int $width, int $height): void {
    inlineAttribute($this, 'contact_emails', 'email', ['allow_multiple' => true, 'max_values' => 5]);
    inlineAttribute($this, 'nickname', 'text');
    $opportunity = inlineOpportunity($this, ['contact_emails' => ['first.long.address@example.com', 'second.long.address@example.com', 'third.long.address@example.com']]);
    $visible = sprintf('[...document.querySelectorAll(`%s a[href^=mailto]`)].filter((a) => a.checkVisibility()).length', inlineRow('contact_emails'));
    $nickname = sprintf('document.querySelector(`%s`)', inlineRow('nickname'));

    $page = opportunityPage($this, $opportunity, $width, $height)
        ->assertScript('[...document.querySelectorAll(".fi-record-stage-button")].map((button) => button.checkVisibility()).includes(true)', false)
        ->assertScript('document.querySelectorAll(".fi-record-stage-button").length > 0', true)
        ->click('.fi-phone-details-link')
        ->assertVisible('.fi-record-details-sheet[data-open]');
    waitUntil($page, $visible.' === 3');

    $page->assertScript(sprintf('[...document.querySelectorAll(`%s a[href^=mailto]`)].every((a) => a.getBoundingClientRect().right <= window.innerWidth)', inlineRow('contact_emails')), true)
        ->assertScript($nickname.'.hasAttribute("role") || '.$nickname.'.hasAttribute("tabindex")', false)
        ->assertScript($nickname.'.querySelector(".fi-editable-pencil").checkVisibility()', false)
        ->assertScript($nickname.'.querySelector(".fi-editable-add-icon").checkVisibility()', false)
        ->click(inlineRow('nickname').' .fi-in-entry-label-col')
        ->wait(1)
        ->assertMissing('.fi-inline-editing')
        ->assertScript('document.querySelector(".fi-inline-opening")', null)
        ->click('.fi-record-details-sheet .fi-sheet-footer button')
        ->assertVisible('.fi-modal.fi-modal-open input.fi-input >> nth=0')
        ->assertNoJavaScriptErrors();
})->with(['upright' => [320, 568], 'on its side' => [844, 390]]);

it('closes the phone details sheet on a tap outside it', function (): void {
    $page = opportunityPage($this, inlineOpportunity($this), 390, 844)
        ->click('.fi-phone-details-link')
        ->assertVisible('.fi-record-details-sheet[data-open]');

    $page->script("document.querySelector('.fi-topbar').dispatchEvent(new PointerEvent('pointerdown', { bubbles: true, cancelable: true }))");

    $page->assertMissing('.fi-record-details-sheet')->assertNoJavaScriptErrors();
});
