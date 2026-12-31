<?php

declare(strict_types=1);

use App\Data\TableStateData;
use App\Models\TablePreference;
use App\Web\Records\Controllers\RecordPageController;

mutates(RecordPageController::class);

beforeEach(function (): void {
    if (! companiesUiIsReact()) {
        $this->markTestSkipped('Livewire sends its own requests one after another.');
    }

    $this->travelTo('2026-11-13 10:00:00');
    $this->owner = companiesOwner();
    $this->companies = seedCompanies($this->owner, ['Acme Robotics', 'Globex']);
});

function slowRequest(string $method, string $path, int $sendAfter = 0, int $answerAfter = 0): string
{
    return <<<JS
        (() => {
            const { open, send, abort } = XMLHttpRequest.prototype;
            XMLHttpRequest.prototype.open = function (method, url, ...rest) {
                this.isSlow = method.toUpperCase() === '{$method}' && new URL(url, location.href).pathname.endsWith('{$path}');
                return open.call(this, method, url, ...rest);
            };
            XMLHttpRequest.prototype.abort = function () {
                this.isAborted = true;
                abort.call(this);
                this.isSlow && this.onabort?.();
            };
            XMLHttpRequest.prototype.send = function (body) {
                if (!this.isSlow) { return send.call(this, body); }
                const { onload } = this;
                this.onload = () => setTimeout(() => this.isAborted || onload.call(this), {$answerAfter});
                setTimeout(() => this.isAborted || send.call(this, body), {$sendAfter});
            };
        })()
        JS;
}

it('keeps the open tab in the address when an older answer arrives', function (): void {
    $page = openCompanyRecord($this->owner, $this->companies['Globex']);
    $page->script(slowRequest('GET', '', answerAfter: 1500));
    $page->script('window.dispatchEvent(new CustomEvent("record-overview-refresh"))');

    $page->click(byRole('tab', 'Notes'))
        ->assertScript(queryValue('relation'), '3')
        ->wait(2.5)
        ->assertScript(queryValue('relation'), '3')
        ->assertNoJavaScriptErrors();
});

it('keeps a new sort when an older answer arrives', function (): void {
    $names = array_keys($this->companies);
    $page = openCompaniesList($this->owner, '?sort=name:asc')->assertScript(companiesShownIn($names, inOrder: true), $names);
    $page->script(slowRequest('GET', '/companies', answerAfter: 2000));
    $page->script('window.dispatchEvent(new CustomEvent("value-written"))');

    $page->click(byRole('button', 'Company'))
        ->click(byRole('menuitemradio', 'Sort descending'))
        ->assertScript(companiesShownIn($names, inOrder: true), array_reverse($names))
        ->wait(2.5)
        ->assertScript(companiesShownIn($names, inOrder: true), array_reverse($names))
        ->assertNoJavaScriptErrors();
});

it('saves a new sort and the order of the views when a view moves right after the sort', function (): void {
    $view = companiesView($this->owner, 'Hot leads');
    $page = openCompaniesList($this->owner);
    $page->script(slowRequest('PUT', '/companies/table', sendAfter: 1500));

    $page->click(byRole('button', 'Company'))
        ->click(byRole('menuitemradio', 'Sort descending'))
        ->click(byRole('button', 'All companies, switch view'))
        ->hover(byRole('menuitem', 'Hot leads'))
        ->click(viewActions('Hot leads'))
        ->click(byRole('menuitem', 'Move up'));

    $preference = fn (): ?TablePreference => TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($this->owner)->first();
    waitForDatabase($page, fn (): bool => $preference()?->view_order !== null);

    expect($preference())
        ->view_order->toBe([$view->getKey(), 'list'])
        ->state->sort->toBe('name:desc');
    $page->assertNoJavaScriptErrors();
});

it('opens the page of a link at once and still saves two changes made right before it', function (): void {
    $page = openCompaniesList($this->owner);
    $page->script(slowRequest('PUT', '/companies/table', sendAfter: 1500));

    $page->click(byRole('button', 'Company'))
        ->click(byRole('menuitemradio', 'Sort descending'))
        ->click(byRole('button', 'Company'))
        ->click(byRole('menuitem', 'Pin to left'))
        ->click('aside a[href$="/notes"]')
        ->assertPathEndsWith('/notes');

    $state = fn (): ?TableStateData => TablePreference::query()->withoutGlobalScopes()->whereBelongsTo($this->owner)->first()?->state;
    waitForDatabase($page, fn (): bool => $state()?->pinned === ['name']);

    expect($state()->sort)->toBe('name:desc');
    $page->assertPathEndsWith('/notes')->assertNoJavaScriptErrors();
});
