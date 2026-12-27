<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\People;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\Sequences\Actions\SaveSequence;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Models\MailboxConsent;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceMember;

pest()->group('webkit');

mutates(Sequences::class);

beforeEach(function (): void {
    $this->withVite();
    $this->user = User::factory()->withWorkspace()->create(['name' => 'Dana Park']);
    $this->workspace = $this->user->currentWorkspace;
    $this->path = "/app/{$this->workspace->slug}/sequences";
});

it('opens Sequences from a short dashboard with Get started expanded', function (): void {
    visitAs($this->user, "/app/{$this->workspace->slug}", 1280, 720)
        ->assertVisible('[data-testid="activation-step"] >> nth=0')
        ->click('.fi-sidebar-nav a[href$="/sequences"]')
        ->assertPathIs($this->path)
        ->assertSee('No sequences yet')
        ->assertVisible('[data-testid="activation-step"] >> nth=0')
        ->assertNoJavaScriptErrors();
});

it("finds only this workspace's sequences", function (): void {
    $save = resolve(SaveSequence::class);
    $other = User::factory()->withWorkspace()->create();
    $member = User::factory()->create(['name' => 'Amira Flores', 'current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $save->execute($other, null, ['name' => 'Other workspace'], 0);
    $save->execute($this->user, null, ['name' => 'Renewal follow-up'], 0);
    $save->execute($member, null, ['name' => 'Renewal reminder'], 0);
    $save->execute($this->user, null, ['name' => 'Event invitation'], 0);

    $page = visitAs($this->user, $this->path, 1440, 900)
        ->assertSee('Renewal follow-up')
        ->assertDontSee('Other workspace')
        ->assertScript('document.querySelectorAll(".fi-topbar-page-heading h1").length', 1)
        ->assertScript('document.querySelectorAll(\'.fi-sidebar a[href$="/sequences"]\').length', 1)
        ->click('[data-sequence-search]')
        ->type('#sequence-search', 'renewal')
        ->assertDontSee('Event invitation')
        ->click('[data-sequence-sort]')
        ->click('[data-sort="name"]')
        ->assertQueryStringHas('sort', 'name')
        ->keys('[data-sequence-filter]', 'Enter')
        ->assertFocused('#author-search');

    $page->script(<<<'JS'
        const input = document.querySelector('#author-search');
        input.value = 'Dana';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new KeyboardEvent('keydown', { key: 'ArrowDown', bubbles: true, cancelable: true }));
        JS);

    $page->assertDontSee('Amira Flores')
        ->assertFocused('[data-author="'.$this->user->getKey().'"]')
        ->keys(':focus', 'Enter')
        ->assertDontSee('Renewal reminder')
        ->click('[data-sequence-views]')
        ->click('[data-display="table"]')
        ->assertVisible('[data-sequences-table]')
        ->assertSee('Renewal follow-up')
        ->click('Renewal follow-up')
        ->assertVisible('[data-add-step]')
        ->click('.fi-record-breadcrumb-link')
        ->assertFocused('[data-sequences-table] [data-open-sequence]')
        ->click('[data-sequences-table] [data-sequence-menu]')
        ->click('[data-rename-sequence]')
        ->assertFocused('#sequence-name')
        ->keys('#sequence-name', 'Escape')
        ->assertFocused('[data-sequences-table] [data-sequence-menu]')
        ->assertValue('#sequence-search', 'renewal')
        ->assertQueryStringHas('author', $this->user->getKey())
        ->assertQueryStringHas('display', 'table')
        ->click('[data-clear-author]')
        ->assertSee('Renewal reminder')
        ->assertDontSee('Event invitation')
        ->assertNoJavaScriptErrors();
});

it('offers to create the first sequence from the empty library', function (): void {
    visitAs($this->user, $this->path, 1440, 900)
        ->assertSee('No sequences yet')
        ->keys('[data-create-first-sequence]', 'Enter')
        ->assertFocused('#sequence-name')
        ->keys('#sequence-name', 'Escape')
        ->assertFocused('[data-create-first-sequence]')
        ->assertNoJavaScriptErrors();
});

it('draws the table view like the table of people', function (): void {
    resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up'], 0);
    People::factory()->for($this->workspace)->create(['name' => 'Lee Park']);
    $look = fn (string $table): string => <<<JS
        (() => {
            const cell = document.querySelector('$table thead th:not(.fi-ta-selection-cell)');
            const text = getComputedStyle(cell.querySelector('.fi-ta-header-cell-sort-btn') ?? cell);
            return [Math.round(cell.getBoundingClientRect().height), text.fontSize, text.fontWeight, text.color];
        })()
        JS;

    $people = visitAs($this->user, "/app/{$this->workspace->slug}/people", 1440, 900)
        ->assertSee('Lee Park')->script($look('.fi-ta-table'));

    visitAs($this->user, "$this->path?display=table", 1440, 900)
        ->assertVisible('[data-sequences-table]')
        ->assertScript($look('[data-sequences-table]'), $people)
        ->assertCount('[data-sequences-table] th[scope=col]', 5)
        ->assertNoJavaScriptErrors();
});

it('fills the width with a grouped table and opens a sequence from anywhere on its row', function (int $width, int $height): void {
    foreach (['Renewal follow-up', str_repeat('Quarterly renewal ', 10)] as $name) {
        resolve(SaveSequence::class)->execute($this->user, null, ['name' => $name], 0);
    }

    visitAs($this->user, "$this->path?display=table&group=status", $width, $height)
        ->assertVisible('[data-sequence-group-heading]')
        ->assertScript(<<<'JS'
            [...document.querySelectorAll('[data-sequences-table] .fi-ta-row')].map((row) => {
                const cells = [...row.cells].filter((cell) => cell.offsetWidth > 0);
                return Math.round(cells.at(-1).getBoundingClientRect().right) === innerWidth && row.querySelector('[data-open-sequence]').offsetHeight < 30;
            })
            JS, [true, true])
        ->assertScript('document.querySelector(".fi-layout").scrollWidth', $width)
        ->click('.fi-ta-row:last-child [data-sequence-status]:visible')
        ->assertVisible('[data-add-step]')
        ->assertSee('Renewal follow-up')
        ->assertNoJavaScriptErrors();
})->with(['phone' => [320, 568], 'tablet' => [768, 1024]]);

it('asks before a member withdraws a mailbox consent they cannot give back', function (int $width, int $height): void {
    $member = User::factory()->create(['name' => 'Tom Teammate', 'current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Viewer->value]);
    $mailbox = ConnectedAccount::withoutEvents(fn () => ConnectedAccount::factory()->create(['workspace_id' => $this->workspace->getKey(), 'user_id' => $member->getKey()]));
    foreach (['Renewal follow-up', 'Event invitation'] as $name) {
        $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => $name], 0);
        MailboxConsent::query()->create([
            'workspace_id' => $this->workspace->getKey(), 'sequence_id' => $sequence->getKey(), 'connected_account_id' => $mailbox->getKey(), 'user_id' => $member->getKey(),
        ]);
    }
    $given = fn (): int => MailboxConsent::query()->withoutGlobalScopes()->whereNull('revoked_at')->count();

    $page = visitAs($member, $this->path, $width, $height)
        ->assertCount('[data-revoke-own-consent]', 2)
        ->click('[data-revoke-own-consent] >> nth=0')
        ->assertSeeIn('.fi-modal-window:visible', __('sequences::authority.revoke_own_consent_hint'))
        ->assertScript('document.activeElement.closest(".fi-modal-window") !== null');
    expect($given())->toBe(2);

    $page->keys('.fi-modal-window:visible', 'Escape')
        ->assertScript('document.activeElement === document.querySelector("[data-revoke-own-consent]")');
    expect($given())->toBe(2);

    $page->keys('[data-revoke-own-consent] >> nth=0', 'Enter')
        ->click('.fi-modal-window:visible button[type=submit]')
        ->assertCount('[data-revoke-own-consent]', 1)
        ->assertFocused('[data-revoke-own-consent]');
    expect($given())->toBe(1);

    $page->keys('[data-revoke-own-consent]', 'Enter')
        ->click('.fi-modal-window:visible button[type=submit]')
        ->assertMissing('[data-own-consents]')
        ->assertFocused('[data-sequence-sort]')
        ->assertScript('document.documentElement.scrollWidth', $width)
        ->assertNoJavaScriptErrors();
    expect($given())->toBe(0);
})->with(['desktop' => [1440, 900], 'phone' => [390, 844]]);

it('restores all cards and focus when Escape clears a completed search', function (): void {
    $save = resolve(SaveSequence::class);
    $save->execute($this->user, null, ['name' => 'Demo follow-up'], 0);
    $save->execute($this->user, null, ['name' => 'Annual renewal'], 0);

    visitAs($this->user, $this->path, 1440, 900)
        ->assertVisible('[data-testid="activation-step"] >> nth=0')
        ->assertSee('Annual renewal')
        ->click('[data-sequence-search]')
        ->type('#sequence-search', 'demo')
        ->assertDontSee('Annual renewal')
        ->assertSee('Demo follow-up')
        ->keys('#sequence-search', 'Escape')
        ->assertFocused('[data-sequence-search]')
        ->assertQueryStringMissing('search')
        ->assertSee('Annual renewal')
        ->assertScript('document.querySelectorAll("[data-sequence-card]").length', 2)
        ->assertVisible('[data-testid="activation-step"] >> nth=0')
        ->back()
        ->assertQueryStringHas('search', 'demo')
        ->assertDontSee('Annual renewal')
        ->assertVisible('#sequence-search')
        ->assertValue('#sequence-search', 'demo')
        ->click('[data-clear-search]')
        ->assertSee('Annual renewal')
        ->assertFocused('#sequence-search')
        ->assertMissing('[data-clear-search]')
        ->assertNoJavaScriptErrors();
});

it('keeps a decimal search literal after reloading the library', function (): void {
    $save = resolve(SaveSequence::class);
    $save->execute($this->user, null, ['name' => 'Release v2.0'], 0);
    $save->execute($this->user, null, ['name' => 'Release v2.1'], 0);

    visitAs($this->user, $this->path, 1440, 900)
        ->assertSee('Release v2.1')
        ->click('[data-sequence-search]')
        ->type('#sequence-search', '2.0')
        ->assertDontSee('Release v2.1')
        ->assertQueryStringHas('search', '2.0')
        ->refresh()
        ->assertSee('Release v2.0')
        ->assertValue('#sequence-search', '2.0')
        ->assertDontSee('Release v2.1')
        ->assertNoJavaScriptErrors();
});

it('restores cards and the matching page when navigating back from table view', function (): void {
    $save = resolve(SaveSequence::class);
    foreach (range(1, 25) as $number) {
        $save->execute($this->user, null, ['name' => "Renewal {$number}"], 0);
    }

    visitAs($this->user, $this->path, 1440, 900)
        ->click('.fi-pagination-item[rel="next"] button')
        ->assertQueryStringHas('page', '2')
        ->assertScript('document.querySelectorAll("[data-sequence-card]").length', 1)
        ->click('[data-sequence-views]')
        ->click('[data-display="table"]')
        ->assertVisible('[data-sequences-table]')
        ->assertQueryStringHas('display', 'table')
        ->back()
        ->assertQueryStringMissing('display')
        ->assertVisible('[data-sequence-card] >> nth=0')
        ->assertQueryStringHas('page', '2')
        ->assertScript('document.querySelectorAll("[data-sequence-card]").length', 1)
        ->back()
        ->assertQueryStringMissing('page')
        ->assertScript('document.querySelectorAll("[data-sequence-card]").length', 24)
        ->assertNoJavaScriptErrors();
});

it('creates and renames a draft on a phone without spilling past the viewport', function (): void {
    $name = str_repeat('Quarterly renewal ', 10).'follow-up';
    $fits = 'document.querySelector(".fi-layout").scrollWidth <= document.querySelector(".fi-layout").clientWidth';

    $page = visitAs($this->user, $this->path, 390, 844)->assertSee('No sequences yet');
    $page->click('.fi-phone-bar-btn[data-new-sequence]')
        ->type('#sequence-name', $name)
        ->click('[data-save-sequence]')
        ->assertVisible('[data-add-step]')
        ->assertSee($name)
        ->assertScript($fits)
        ->click('.fi-record-breadcrumb-link')
        ->assertSee($name)
        ->assertScript($fits)
        ->assertScript('(() => { const label = document.querySelector("[data-sequence-card] .fi-badge-label"); return label.scrollWidth <= label.clientWidth; })()')
        ->click('[data-sequence-menu]')
        ->click('[data-rename-sequence]')
        ->assertValue('#sequence-name', $name)
        ->type('#sequence-name', 'Annual renewal')
        ->keys('#sequence-name', 'Enter')
        ->assertSee('Annual renewal')
        ->click('[data-sequence-search]')
        ->assertFocused('#sequence-search')
        ->assertScript($fits)
        ->assertNoJavaScriptErrors();

    $this->assertDatabaseHas(Sequence::class, ['name' => 'Annual renewal', 'revision' => 2]);
});

it('returns to the same card and scroll position on a phone, where the page scrolls and not the panel', function (): void {
    foreach (range(1, 20) as $number) {
        resolve(SaveSequence::class)->execute($this->user, null, ['name' => "Renewal {$number}"], 0);
    }

    $page = visitAs($this->user, $this->path, 390, 844)->assertSee('Renewal 1');
    $page->script('document.querySelector("[data-sequence-card]:last-child").scrollIntoView({ block: "center" })');
    $position = $page->script('window.scrollY');
    expect($position)->toBeGreaterThan(0);

    $page->click('[data-sequence-card]:last-child [data-open-sequence]')->assertVisible('[data-add-step]')
        ->click('.fi-record-breadcrumb-link')->assertFocused('[data-sequence-card]:last-child [data-open-sequence]')
        ->assertScript('window.scrollY', $position)->assertNoJavaScriptErrors();
});

it('returns to the same card and scroll position on cancel and after visiting People', function (): void {
    $save = resolve(SaveSequence::class);
    foreach (range(1, 20) as $number) {
        $save->execute($this->user, null, ['name' => "Renewal {$number}"], 0);
    }

    $page = visitAs($this->user, $this->path.'?search=Renewal', 1440, 600)
        ->assertSee('Renewal 1');

    $page->script('document.querySelector("[data-sequence-card]:last-child").scrollIntoView({ block: "center" })');
    $scroll = 'document.querySelector(".fi-app-main-wrapper > .fi-layout").scrollTop';
    $position = $page->script($scroll);
    expect($position)->toBeGreaterThan(0);

    $page->click('[data-sequence-card]:last-child [data-sequence-menu]')
        ->click('[data-sequence-card]:last-child [data-rename-sequence]')
        ->assertFocused('#sequence-name')
        ->click('Cancel')
        ->assertFocused('[data-sequence-card]:last-child [data-sequence-menu]')
        ->assertScript($scroll, $position)
        ->click('[data-sequence-card]:last-child [data-open-sequence]')
        ->assertVisible('[data-add-step]')
        ->click('.fi-record-breadcrumb-link')
        ->assertFocused('[data-sequence-card]:last-child [data-open-sequence]')
        ->assertScript($scroll, $position)
        ->keys(':focus', 'Enter')
        ->assertVisible('[data-add-step]')
        ->click('.fi-record-breadcrumb-link')
        ->assertFocused('[data-sequence-card]:last-child [data-open-sequence]')
        ->assertScript($scroll, $position)
        ->assertValue('#sequence-search', 'Renewal')
        ->click('a.fi-sidebar-item-btn[href$="/people"]')
        ->assertSee('No people')
        ->assertScript($scroll, 0)
        ->back()
        ->assertSee('Renewal 1')
        ->assertQueryStringHas('search', 'Renewal')
        ->assertValue('#sequence-search', 'Renewal')
        ->assertScript($scroll, $position)
        ->assertNoJavaScriptErrors();
});

it('shares a sequence from the keyboard and keeps the focus in the dialog', function (): void {
    $member = User::factory()->create(['name' => 'Tom Teammate', 'current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up'], 0);
    $sequence->update(['access' => SequenceAccess::None]);
    $level = fn (): ?SequenceAccess => SequenceMember::query()->withoutGlobalScopes()->first()?->access;

    $page = visitAs($this->user, $this->path, 1440, 900)
        ->click('[data-sequence-menu]')
        ->click('[data-share-sequence]')
        ->assertFocused('[data-share-everyone]')
        ->keys('[data-add-person]', 'Enter')
        ->assertFocused('[data-add-person-panel] input')
        ->keys('[data-add-person-panel] input', 'ArrowDown')
        ->assertFocused("[data-person=\"{$member->getKey()}\"]")
        ->keys(':focus', 'Enter')
        ->assertFocused("[data-shared-with=\"{$member->getKey()}\"] select");
    expect($level())->toBe(SequenceAccess::View);

    $page->select("[data-shared-with=\"{$member->getKey()}\"] select", SequenceAccess::Enroll->value)->wait(0.5);
    expect($level())->toBe(SequenceAccess::Enroll);

    $page->keys('[data-remove-person]', 'Enter')
        ->assertFocused('[data-add-person]')
        ->assertMissing('[data-shared-with]')
        ->keys('[data-add-person]', 'Escape')
        ->assertFocused('[data-sequence-menu]')
        ->assertNoJavaScriptErrors();
    expect($level())->toBeNull();
});

it('opens the menu of a card and the people to share with as sheets nothing draws over', function (): void {
    $member = User::factory()->create(['name' => 'Tom Teammate', 'current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    foreach (range(1, 6) as $number) {
        resolve(SaveSequence::class)->execute($this->user, null, ['name' => "Renewal {$number}"], 0);
    }
    $covered = fn (string $panel): string => <<<JS
        (() => {
            const sheet = document.querySelector('$panel').closest('.fi-dropdown-panel');
            const { left, top, width, height } = sheet.getBoundingClientRect();
            const spots = [];
            for (let x = left + 8; x < left + width; x += 16) {
                for (let y = top + 16; y < top + height; y += 16) spots.push([x, y]);
            }
            return width === innerWidth && spots.every(([x, y]) => sheet.contains(document.elementFromPoint(x, y)));
        })()
        JS;

    visitAs($this->user, $this->path, 390, 844)
        ->click('[data-sequence-menu] >> nth=0')
        ->wait(0.4)
        ->assertScript($covered('[data-sequence-menu-panel]'))
        ->click('[data-share-sequence] >> nth=0')
        ->click('[data-add-person]')
        ->wait(0.4)
        ->assertScript($covered('[data-add-person-panel]'))
        ->click("[data-person=\"{$member->getKey()}\"]")
        ->assertVisible("[data-shared-with=\"{$member->getKey()}\"]")
        ->assertNoJavaScriptErrors();
});

it('shows a reader every step whole on a small phone', function (): void {
    $member = User::factory()->create(['current_workspace_id' => $this->workspace->getKey()]);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $file = EmailAttachment::composeImagesDirectory((string) $this->workspace->getKey()).'/plans.pdf';
    Storage::fake(EmailAttachment::disk())->put($file, 'Plans');
    $sequence = resolve(SaveSequence::class)->execute($this->user, null, ['name' => 'Renewal follow-up', 'steps' => [
        ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Send the plans', 'subject' => 'The plans', 'body' => '<p>Here they are.</p>',
            'attachments' => [['path' => $file, 'name' => 'All yearly plans for the northern region 2027.pdf', 'size' => 5]]],
        ['id' => (string) Str::ulid(), 'kind' => 'task', 'title' => 'Call about the plans', 'gap' => 2],
    ]], 0);
    $sequence->update(['access' => SequenceAccess::View]);

    visitAs($member, $this->path.'/'.$sequence->id, 320, 568)->assertSee('Call about the plans')
        ->assertScript('[...document.querySelectorAll("[data-read-step]")].every((step) => step.getBoundingClientRect().right <= innerWidth)')
        ->assertNoJavaScriptErrors();
});
