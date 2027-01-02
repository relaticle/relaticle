<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Actions\SuppressAddress;
use Relaticle\Sequences\Http\Controllers\UnsubscribeController;
use Relaticle\Sequences\Http\UnsubscribeLink;
use Relaticle\Sequences\Livewire\Suppressions;
use Relaticle\Sequences\Models\SequenceSuppression;

pest()->group('webkit');

mutates(Suppressions::class, UnsubscribeController::class);

beforeEach(function (): void {
    $this->withVite();
    $this->travelTo('2027-01-04 09:00:00');
    $this->owner = User::factory()->withWorkspace()->create(['name' => 'Olivia Owner', 'timezone' => 'UTC']);
    $this->workspace = $this->owner->currentWorkspace;
    $this->workspace->update(['name' => 'Acme Sales']);
    resolve(CurrentWorkspace::class)->set($this->workspace);
    $this->link = fn (string $address): string => (string) parse_url(UnsubscribeLink::for($this->workspace, $address), PHP_URL_PATH);
    $this->suppress = fn (string $address, string $reason = SequenceSuppression::OPTED_OUT) => resolve(SuppressAddress::class)->execute($this->workspace, $address, $reason, 'test:'.$address);
    $this->rows = fn (): array => DB::table('sequence_suppressions')->where('workspace_id', $this->workspace->id)->orderBy('created_at')->orderBy('id')
        ->get(['address', 'reason', 'recorded_by', 'lifted_by'])->map(fn (object $row): array => (array) $row)->all();
});

it('asks before it unsubscribes, confirms by keyboard and stays done on a second visit', function (): void {
    $path = ($this->link)('Lee@Northwind.test');

    $page = $this->visit($path, ['viewport' => ['width' => 390, 'height' => 844]])
        ->assertSeeIn('[data-unsubscribe] h1', 'Stop emails from Acme Sales?')->assertSeeIn('[data-unsubscribe]', 'lee@northwind.test')->assertTitleContains('Stop emails from Acme Sales?')
        ->assertDontSee('Olivia Owner')->assertScript('document.documentElement.scrollWidth', 390);
    expect(($this->rows)())->toBe([]);

    $page->keys('[data-confirm-unsubscribe]', 'Enter')
        ->assertSeeIn('[data-unsubscribe] h1', 'You are unsubscribed')->assertSeeIn('[data-unsubscribe]', 'Acme Sales sends no more follow-up emails to this address.')
        ->assertSeeIn('[data-unsubscribe]', 'lee@northwind.test')->assertTitleContains('You are unsubscribed')
        ->assertMissing('[data-confirm-unsubscribe]')
        ->assertScript('document.documentElement.scrollWidth', 390)->assertNoJavaScriptErrors();
    expect(($this->rows)())->toBe([['address' => 'lee@northwind.test', 'reason' => 'unsubscribed', 'recorded_by' => null, 'lifted_by' => null]]);

    $this->visit($path)->assertSee('You are unsubscribed')->assertMissing('[data-confirm-unsubscribe]');
    expect(($this->rows)())->toHaveCount(1);
});

it('shows a plain page for a damaged link', function (): void {
    $this->visit(($this->link)('lee@northwind.test').'x', ['viewport' => ['width' => 1440, 'height' => 900]])
        ->assertSee('This link is not valid')->assertDontSee('Acme Sales')->assertDontSee('northwind')
        ->assertMissing('[data-confirm-unsubscribe]')->assertNoJavaScriptErrors();
    expect(($this->rows)())->toBe([]);
});

it('adds, finds and lifts a suppressed address from the library by keyboard', function (): void {
    ($this->suppress)('kim@harborline.test');
    ($this->suppress)('ada@initech.test', SequenceSuppression::UNSUBSCRIBED);

    visitAs($this->owner, "/app/{$this->workspace->slug}/sequences", 1440, 900)
        ->click('[data-open-suppressions]:visible')
        ->assertSeeIn('[data-suppression-list]', 'kim@harborline.test')->assertSeeIn('[data-suppression-list]', 'Unsubscribed with the link')
        ->assertCount('[data-lift]', 1)->assertSee('An address that unsubscribed with the link stays on the list.')
        ->assertSeeIn('[data-suppression-list]', 'Jan 4, 2027 09:00')
        ->type('[data-suppression-search]', 'nobody')->assertSeeIn('[data-suppression-list]', 'No matching addresses')
        ->type('[data-suppress-address]', 'Lee')->click('[data-add-suppression]')
        ->assertSeeIn('#suppression-error', 'Enter a complete email address, such as name@company.com.')->assertFocused('[data-suppress-address]')
        ->type('[data-suppress-address]', 'Lee@Northwind.test')->click('[data-add-suppression]')
        ->assertSeeIn('.fi-no', 'Sequences no longer email lee@northwind.test.')->assertFocused('[data-suppress-address]')
        ->assertSeeIn('[data-suppression-list]', 'lee@northwind.test')->assertSeeIn('[data-suppression-list]', 'Olivia Owner')
        ->assertValue('[data-suppress-address]', '')
        ->type('[data-suppression-search]', 'harbor')
        ->assertDontSeeIn('[data-suppression-list]', 'lee@northwind.test')
        ->keys('[data-lift]', 'Enter')->assertFocused('[data-confirm-lift]')->assertMissing('[data-lift]')
        ->keys('[data-confirm-lift]', 'Escape')->assertFocused('[data-lift]')
        ->keys('[data-lift]', 'Enter')->keys('[data-confirm-lift]', 'Enter')
        ->assertSeeIn('[data-suppression-list]', 'No matching addresses')->assertFocused('[data-suppress-address]')->assertSee('The address is off the list.')
        ->assertScript('document.documentElement.scrollWidth', 1440)->assertNoJavaScriptErrors();

    expect(($this->rows)())->toBe([
        ['address' => 'kim@harborline.test', 'reason' => 'opted_out', 'recorded_by' => null, 'lifted_by' => $this->owner->id],
        ['address' => 'ada@initech.test', 'reason' => 'unsubscribed', 'recorded_by' => null, 'lifted_by' => null],
        ['address' => 'lee@northwind.test', 'reason' => 'opted_out', 'recorded_by' => $this->owner->id, 'lifted_by' => null],
    ]);
});

it('shows a member the list without the lift control on a phone', function (): void {
    ($this->suppress)('kim@harborline.test');
    $member = User::factory()->create(['name' => 'Tom Teammate', 'current_workspace_id' => $this->workspace->id, 'timezone' => 'UTC']);
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);

    visitAs($member, "/app/{$this->workspace->slug}/sequences", 390, 844)
        ->click('[data-open-suppressions]:visible')
        ->assertSeeIn('[data-suppression-list]', 'kim@harborline.test')
        ->assertMissing('[data-lift]')->assertSee('Only an owner or admin can remove an address.')
        ->assertScript('document.documentElement.scrollWidth', 390)->assertNoJavaScriptErrors();
});
