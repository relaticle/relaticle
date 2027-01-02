<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\People;
use App\Web\Records\Controllers\RecordFieldController;

mutates(RecordFieldController::class);

pest()->group('webkit');

beforeEach(function (): void {
    $this->owner = companiesOwner();
    $this->workspace = $this->owner->currentWorkspace;
    $this->actingAs($this->owner);
});

it('saves a text with Enter or by leaving it, and gives it up with Escape, without moving the rows', function (): void {
    $motto = inlineAttribute($this->workspace, 'motto');
    $city = inlineAttribute($this->workspace, 'city');
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['motto' => 'Ship it', 'city' => 'Oslo']]);
    [$mottoRow, $cityRow] = [inlineRow('custom_attributes.motto'), inlineRow('custom_attributes.city')];

    $page = openCompanyRecord($this->owner, $company);
    $before = boxOf($page, $mottoRow);

    $page->click($mottoRow)->assertVisible("{$mottoRow} >> input");
    expect(boxOf($page, $mottoRow))->toBe($before);

    $page->fill("{$mottoRow} >> input", 'Gone')
        ->keys("{$mottoRow} >> input", 'Escape')
        ->assertMissing("{$mottoRow} >> input")
        ->assertSeeIn($mottoRow, 'Ship it')
        ->assertVisible("{$mottoRow} >> button:focus")
        ->click($mottoRow)
        ->fill("{$mottoRow} >> input", 'Ship it well')
        ->keys("{$mottoRow} >> input", 'Enter');
    assertInlineSaved($page, 'custom_attributes.motto')
        ->assertMissing("{$mottoRow} >> input")
        ->assertSeeIn($mottoRow, 'Ship it well')
        ->assertVisible("{$mottoRow} >> button:focus")
        ->click($mottoRow)
        ->fill("{$mottoRow} >> input", 'Ship it today')
        ->click($cityRow)
        ->assertVisible("{$cityRow} >> input");
    assertInlineSaved($page, 'custom_attributes.motto')->assertNoJavaScriptErrors();

    expect(inlineValue($company, $motto))->toBe('Ship it today')
        ->and(inlineValue($company, $city))->toBe('Oslo');
});

it('saves a choice, a date and a switch at once, and clears them', function (): void {
    $tier = inlineAttribute($this->workspace, 'tier', 'select', ['Gold', 'Silver']);
    $since = inlineAttribute($this->workspace, 'since', 'date');
    $vip = inlineAttribute($this->workspace, 'vip', 'toggle');
    $company = Company::factory()->for($this->workspace)->create();
    [$tierRow, $sinceRow, $vipRow] = array_map(fn (string $code): string => inlineRow("custom_attributes.{$code}"), ['tier', 'since', 'vip']);

    $page = openCompanyRecord($this->owner, $company)
        ->click("{$tierRow} >> ".byRole('button', 'Add Tier'))
        ->click(byRole('option', 'Silver'));
    assertInlineSaved($page, 'custom_attributes.tier')->assertSeeIn($tierRow, 'Silver');
    expect((string) inlineValue($company, $tier))->toBe((string) $tier->options->firstWhere('name', 'Silver')->getKey());

    $page->click($tierRow)->click("{$tierRow} >> [aria-label=\"Clear selection\"]");
    assertInlineSaved($page, 'custom_attributes.tier')->assertSeeIn($tierRow, 'Add Tier');
    expect(inlineValue($company, $tier))->toBeNull();

    $page->click("{$sinceRow} >> ".byRole('button', 'Add Since'))
        ->click('[data-slot=popover-content] td:not([data-outside]) button >> internal:text="15"s');
    assertInlineSaved($page, 'custom_attributes.since');
    expect(inlineValue($company, $since)->format('j'))->toBe('15');

    $page->click($sinceRow)->click("{$sinceRow} >> [aria-label=\"Clear selection\"]");
    assertInlineSaved($page, 'custom_attributes.since')->assertSeeIn($sinceRow, 'Add Since');
    expect(inlineValue($company, $since))->toBeNull();

    $page->click($vipRow)->click("{$vipRow} >> [role=switch]");
    assertInlineSaved($page, 'custom_attributes.vip')->assertNoJavaScriptErrors();
    expect(inlineValue($company, $vip))->toBeTrue();
});

it('edits a list and a long text in a box over the row, and one address under it', function (): void {
    $tags = inlineAttribute($this->workspace, 'labels', 'tags-input');
    $story = inlineAttribute($this->workspace, 'story', 'textarea');
    $mail = inlineAttribute($this->workspace, 'mail', 'email');
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['labels' => ['vip'], 'story' => 'One']]);
    [$tagsRow, $storyRow, $mailRow] = array_map(fn (string $code): string => inlineRow("custom_attributes.{$code}"), ['labels', 'story', 'mail']);
    $box = '[data-slot=popover-content]';

    $page = openCompanyRecord($this->owner, $company)->click($tagsRow)->assertVisible($box)->wait(0.3);
    expect(abs(boxOf($page, $box)['y'] - boxOf($page, $tagsRow)['y']))->toBeLessThan(2.0);

    $page->fill("{$box} >> input", 'renewal')->click('main h2 >> internal:text="Highlights"s');
    assertInlineSaved($page, 'custom_attributes.labels');
    expect(collect(inlineValue($company, $tags))->all())->toBe(['vip', 'renewal']);

    $page->click($storyRow)->assertVisible("{$box} >> textarea")->fill("{$box} >> textarea", "One\nTwo")->keys("{$box} >> textarea", 'Control+Enter');
    assertInlineSaved($page, 'custom_attributes.story')->assertMissing($box);
    expect(inlineValue($company, $story))->toBe("One\nTwo");

    $page->click("{$mailRow} >> ".byRole('button', 'Add Mail'))->assertVisible("{$box} >> input")->wait(0.3);
    expect(boxOf($page, $box)['y'])->toBeGreaterThan(boxOf($page, $mailRow)['y'] + boxOf($page, $mailRow)['height']);

    $page->fill("{$box} >> input", 'nope')->keys("{$box} >> input", 'Enter')
        ->assertVisible("{$box} >> [data-slot=field-error]")
        ->assertValue("{$box} >> input", 'nope')
        ->fill("{$box} >> input", 'sam@acme.test')
        ->keys("{$box} >> input", 'Enter');
    assertInlineSaved($page, 'custom_attributes.mail')->assertNoJavaScriptErrors();
    expect(collect(inlineValue($company, $mail))->all())->toBe(['sam@acme.test']);
});

it('edits a rich text in a window of its own', function (): void {
    $brief = inlineAttribute($this->workspace, 'brief', 'rich-editor');
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['brief' => '<p>Old</p>']]);

    $page = openCompanyRecord($this->owner, $company)
        ->click(inlineRow('custom_attributes.brief'))
        ->assertVisible(inRole('dialog', 'Brief', '[contenteditable=true]'))
        ->click(inRole('dialog', 'Brief', '[contenteditable=true]'))
        ->keys(inRole('dialog', 'Brief', '[contenteditable=true]'), ['End', '!'])
        ->click(inRole('dialog', 'Brief', byRole('button', 'Save')));
    assertInlineSaved($page, 'custom_attributes.brief')->assertMissing(byRole('dialog', 'Brief'))->assertNoJavaScriptErrors();

    expect(inlineValue($company, $brief))->toContain('!');
});

it('changes the company of a person, whose link still opens the company', function (): void {
    [$acme, $globex] = array_values(seedCompanies($this->owner, ['Acme', 'Globex']));
    $person = People::factory()->for($this->workspace)->for($acme)->create(['name' => 'Priya Raman']);
    $row = inlineRow('company_id');
    $this->withVite();

    $page = visitAs($this->owner, "/app/{$this->workspace->slug}/people/{$person->getKey()}", 1440, 900)
        ->hover($row)
        ->click("{$row} >> ".byRole('button', 'Edit Company'))
        ->click(byRole('option', 'Globex'));
    assertInlineSaved($page, 'company_id')->assertSeeIn($row, 'Globex');
    expect($person->refresh()->company_id)->toBe($globex->getKey());

    $page->click("{$row} >> a")->assertPathEndsWith("/companies/{$globex->getKey()}")->assertNoJavaScriptErrors();
});

it('keeps what was typed when the save fails, and saves it on Retry', function (): void {
    $motto = inlineAttribute($this->workspace, 'motto');
    $company = Company::factory()->for($this->workspace)->create(['custom_attributes' => ['motto' => 'Ship it']]);
    $row = inlineRow('custom_attributes.motto');

    $page = openCompanyRecord($this->owner, $company);
    $page->script('(() => { const send = window.fetch; let hasFailed = false; window.fetch = (url, options) => { if (options?.method === "PUT" && !hasFailed) { hasFailed = true; return Promise.reject(new TypeError("offline")); } return send(url, options); }; })()');

    $page->click($row)
        ->fill("{$row} >> input", 'Ship it well')
        ->keys("{$row} >> input", 'Enter')
        ->assertSeeIn($row, "This change wasn't saved.")
        ->assertValue("{$row} >> input", 'Ship it well')
        ->click("{$row} >> ".byRole('button', 'Retry'));
    assertInlineSaved($page, 'custom_attributes.motto')->assertNoJavaScriptErrors();

    expect(inlineValue($company, $motto))->toBe('Ship it well');
});
