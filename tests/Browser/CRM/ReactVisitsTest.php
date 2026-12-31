<?php

declare(strict_types=1);

use App\Enums\WorkspaceRole;
use App\Exceptions\ReactPageException;
use App\Models\Company;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Exceptions;

pest()->group('webkit');

it('opens every link to a React page without a new document, and comes back to the same place', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $home = "/app/{$workspace->slug}";
    Company::factory()->count(20)->recycle([$user, $workspace])->create();
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Halden Solar', 'created_at' => now()->subYear()]);
    $person = People::factory()->recycle([$user, $workspace])->create(['name' => 'Ada Quist', 'company_id' => $company->getKey()]);
    $crumb = '[data-slot="frame-main"] a[href$="/companies"]';
    $readAhead = "performance.getEntriesByType('resource').filter(({ name }) => name.endsWith('/companies')).length";

    $page = visitAs($user, "{$home}/companies", 1280, 480)->assertSee('Halden Solar')->assertNoJavaScriptErrors();
    $page->script("window.isSameDocument = true; document.querySelector('[data-table-box]').scrollTo(0, 9999)");
    $scrolled = $page->script("document.querySelector('[data-table-box]').scrollTop");

    $page->click('main td a:has-text("Halden Solar")')
        ->assertPathIs("{$home}/companies/{$company->getKey()}")
        ->click('[role=tab]:has-text("People")')
        ->click('main a:has-text("Ada Quist")')
        ->assertPathIs("{$home}/people/{$person->getKey()}")
        ->back()
        ->assertPathIs("{$home}/companies/{$company->getKey()}")
        ->assertVisible('[role=tab][aria-selected=true]:has-text("People")')
        ->back()
        ->assertPathIs("{$home}/companies")
        ->assertSee('Halden Solar')
        ->assertScript("Math.round(document.querySelector('[data-table-box]').scrollTop)", (int) round($scrolled));

    // A link in a text the server wrote, by the address a chat cites a record with.
    $page->script("performance.clearResourceTimings(); document.querySelector('main').insertAdjacentHTML('beforeend', '<a id=\"cited\" href=\"/r/company/{$company->getKey()}\" style=\"position:fixed;inset:200px auto auto 400px;z-index:50\">Cited</a>')");
    $page->click('#cited')
        ->assertPathIs("{$home}/companies/{$company->getKey()}")
        ->assertScript($readAhead, 0)
        ->hover($crumb)
        ->assertScript($readAhead, 1)
        ->click($crumb)
        ->assertPathIs("{$home}/companies")
        ->assertSee('Halden Solar')
        ->assertScript($readAhead, 1)
        ->assertScript('window.isSameDocument', true)
        ->assertNoJavaScriptErrors();
});

it('comes back to the open tab, also when the page before got its last numbers after the click', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $home = "/app/{$workspace->slug}";
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Halden Solar']);
    $person = People::factory()->recycle([$user, $workspace])->create(['name' => 'Ada Quist', 'company_id' => $company->getKey()]);

    $page = visitAs($user, "{$home}/companies", 1280, 800)->assertSee('Halden Solar');
    $page->script(slowParts(pages: '/people/'));

    $page->click('main td a:has-text("Halden Solar")')
        ->click('[role=tab]:has-text("People")')
        ->click('main a:has-text("Ada Quist")')
        ->assertPathIs("{$home}/people/{$person->getKey()}")
        ->back()
        ->assertPathIs("{$home}/companies/{$company->getKey()}")
        ->assertVisible('[role=tab][aria-selected=true]:has-text("People")')
        ->back()
        ->assertPathIs("{$home}/companies")
        ->assertNoJavaScriptErrors();
});

it('comes back to the open tab, also when it was opened while an answer was on its way into the history', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$workspace->getKey()]);
    $home = "/app/{$workspace->slug}";
    $company = Company::factory()->recycle([$user, $workspace])->create(['name' => 'Halden Solar']);
    $person = People::factory()->recycle([$user, $workspace])->create(['name' => 'Ada Quist', 'company_id' => $company->getKey()]);

    $page = visitAs($user, "{$home}/companies", 1280, 800)->assertSee('Halden Solar');
    $page->script(<<<'JS'
        document.addEventListener('inertia:beforeUpdate', function open({ detail: { page } }) {
            if (new URL(page.url, location.origin).pathname === location.pathname) {
                document.removeEventListener('inertia:beforeUpdate', open);

                const { port1, port2 } = new MessageChannel();
                port1.onmessage = () => {
                    [...document.querySelectorAll('[role=tab]')].find(({ textContent }) => textContent.includes('People')).click();
                    window.isTabOpened = true;
                };
                port2.postMessage(null);
            }
        });
        JS);

    $page->click('main td a:has-text("Halden Solar")')
        ->assertScript('window.isTabOpened', true)
        ->click('main a:has-text("Ada Quist")')
        ->assertPathIs("{$home}/people/{$person->getKey()}")
        ->back()
        ->assertPathIs("{$home}/companies/{$company->getKey()}")
        ->assertVisible('[role=tab][aria-selected=true]:has-text("People")')
        ->assertNoJavaScriptErrors();
});

it('comes back to the page without the form that was saved, also when its answer came after the next click', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', [$user->currentWorkspace->getKey()]);
    $home = "/app/{$user->currentWorkspace->slug}";
    $task = Task::factory()->recycle([$user, $user->currentWorkspace])->create(['title' => 'Call Ada']);
    $task->assignees()->attach($user);

    $page = visitAs($user, $home, 1280, 800)->assertSee('Call Ada');
    $page->script(slowParts(pages: '/companies'));

    $page->click('Call Ada')
        ->assertScript('location.search', "?task={$task->id}")
        ->click('Save changes')
        ->assertScript('location.search', '')
        ->click('aside a[href$="/companies"]')
        ->assertPathIs("{$home}/companies")
        ->back()
        ->assertPathIs($home)
        ->assertScript('location.search', '')
        ->assertSee('Call Ada')
        ->assertDontSee('Edit Call Ada')
        ->assertNoJavaScriptErrors();
});

it('starts anew for a record of another workspace, so the chat speaks for the workspace on screen', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $other = Workspace::factory()->create(['user_id' => $user->getKey()]);
    $user->workspaces()->attach($other, ['role' => WorkspaceRole::Admin->value]);
    config()->set('relaticle.features.react_pages', [$user->currentWorkspace->getKey(), $other->getKey()]);
    $company = Company::factory()->recycle([$user, $other])->create(['name' => 'Halden Solar']);
    app()->forgetScopedInstances();

    $page = visitAs($user, "/app/{$user->currentWorkspace->slug}/companies", 1280, 800)->assertSee('Companies');
    $page->script("document.querySelector('main').insertAdjacentHTML('beforeend', '<a id=\"cited\" href=\"/r/company/{$company->getKey()}\" style=\"position:fixed;inset:200px auto auto 400px;z-index:50\">Cited</a>')");

    $page->click('#cited')
        ->assertPathIs("/app/{$other->slug}/companies/{$company->getKey()}")
        ->assertSee('Halden Solar')
        ->assertScript("document.querySelector('meta[name=workspace]').content", (string) $other->getKey())
        ->assertNoJavaScriptErrors();
});

it('keeps the app around a page that breaks, tells the server once, and draws the next one', function (): void {
    $this->withVite();
    Exceptions::fake();
    $user = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', [$user->currentWorkspace->getKey()]);
    $home = "/app/{$user->currentWorkspace->slug}";

    $page = visitAs($user, "{$home}/companies", 1280, 800)->assertSee('Companies');
    $page->script("window.isSameDocument = true; window.kept = Number.prototype.toLocaleString; Number.prototype.toLocaleString = () => { throw new Error('Broken') }; null");

    $page->click('aside a[href$="/opportunities"]')
        ->assertSeeIn('main [role=alert]', 'Something went wrong')
        ->assertScript('window.isSameDocument', true);
    $page->script('Number.prototype.toLocaleString = window.kept; null');

    $page->click('aside a[href$="/tasks"]')
        ->assertPathIs("{$home}/tasks")
        ->assertDontSee('Something went wrong')
        ->assertScript('window.isSameDocument', true)
        ->click('aside a[href$="/opportunities"]')
        ->assertPathBeginsWith("{$home}/opportunities")
        ->assertDontSee('Something went wrong');

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (ReactPageException $error): bool => $error->getMessage() === 'Error: Broken' && $error->page === 'Boards/Index');
});

it('shows nothing of a member who signed out, neither after Back nor to the next one in the same tab', function (): void {
    $this->withVite();
    $first = User::factory()->withWorkspace()->create(['name' => 'Ada Quist']);
    $next = User::factory()->create(['name' => 'Theo Lang']);
    $workspace = $first->currentWorkspace;
    $workspace->users()->attach($next, ['role' => WorkspaceRole::Member->value]);
    config()->set('relaticle.features.react_pages', ['guests', $workspace->getKey()]);
    $home = "/app/{$workspace->slug}";

    $page = visitAs($first, $home, 1280, 800)
        ->assertVisible('h1:has-text("Ada")')
        ->click(byRole('button', 'User menu'))
        ->click('Sign out')
        ->assertPathIs('/app/login')
        ->back()
        ->assertPathIs('/app/login')
        ->assertDontSee('Ada');

    $this->actingAs($first);
    $page->navigate($home)->assertVisible('h1:has-text("Ada")');
    $this->actingAs($next);
    $page->navigate("{$home}/companies")
        ->assertVisible(byRole('heading', 'Companies'))
        ->back()
        ->assertPathIs($home)
        ->assertVisible('h1:has-text("Theo")');
});

it('leads to the sign-in page when the session has ended before a click', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', ['guests', $user->currentWorkspace->getKey()]);

    $page = visitAs($user, "/app/{$user->currentWorkspace->slug}/companies", 1280, 800)->assertSee('Companies');
    auth()->logout();

    $page->click('aside a[href$="/tasks"]')
        ->assertPathIs('/app/login')
        ->assertPresent('[data-slot="standalone"]');
});

it('keeps what the member typed when the session ends, and saves it after a new sign-in', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->currentWorkspace;
    config()->set('relaticle.features.react_pages', ['guests', $workspace->getKey()]);
    $inboxReads = "window.dispatchEvent(new CustomEvent('databaseNotificationsSent'))";

    $page = visitAs($user, "/app/{$workspace->slug}/companies", 1280, 800)
        ->click(byRole('button', 'New company'))
        ->type('#field-name', 'Halden Solar');
    auth()->logout();

    $page->script($inboxReads);
    $page->assertSee('Your session expired')
        ->assertValue('#field-name', 'Halden Solar')
        ->click('[role=dialog] button[type=submit]')
        ->assertCount('[data-slot=toast]', 1)
        ->assertValue('#field-name', 'Halden Solar');
    $this->actingAs($user);

    $page->click('[role=dialog] button[type=submit]')
        ->assertPathContains('/companies')
        ->assertSee('Halden Solar')
        ->assertNoJavaScriptErrors();

    expect(Company::query()->withoutGlobalScopes()->where('workspace_id', $workspace->getKey())->pluck('name')->all())->toBe(['Halden Solar']);
});

it('shows a message whose font arrives after its text', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', ['guests', $user->currentWorkspace->getKey()]);

    $page = visitAs($user, "/app/{$user->currentWorkspace->slug}/companies", 1280, 800)->assertSee('Companies');
    auth()->logout();

    $page->script(<<<'JS'
        new MutationObserver((_, watch) => {
            if (document.querySelector('[data-slot=toast]')) {
                watch.disconnect();
                document.body.style.letterSpacing = '0.4em';
            }
        }).observe(document.body, { childList: true, subtree: true });
        window.dispatchEvent(new CustomEvent('databaseNotificationsSent'));
    JS);

    $page->assertSee('Your session expired')
        ->assertScript('(({ clientHeight, scrollHeight }) => scrollHeight - clientHeight)(document.querySelector("[data-slot=toast-content]"))', 0)
        ->assertNoJavaScriptErrors();
});

it('opens a notice for a record that is gone, and Back, Forward and the way home still work', function (): void {
    $this->withVite();
    $user = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', [$user->currentWorkspace->getKey()]);
    $home = "/app/{$user->currentWorkspace->slug}";
    $company = Company::factory()->recycle([$user, $user->currentWorkspace])->create(['name' => 'Halden Solar']);

    $page = visitAs($user, "{$home}/companies", 1280, 800)->assertSee('Halden Solar');
    $company->forceDelete();

    $page->click('main td a:has-text("Halden Solar")')
        ->assertPathIs("{$home}/companies/{$company->getKey()}")
        ->assertSee('Page not found')
        ->assertDontSee('Halden Solar')
        ->assertNoAccessibilityIssues(3)
        ->back()
        ->assertPathIs("{$home}/companies")
        ->assertSee('Companies')
        ->forward()
        ->assertSee('Page not found')
        ->click('Back to Relaticle')
        ->assertPathIs($home)
        ->assertPresent('[data-slot="frame-main"]')
        ->assertNoJavaScriptErrors();
});
