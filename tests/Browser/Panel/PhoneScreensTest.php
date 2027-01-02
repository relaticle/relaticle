<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Relaticle\Sequences\Actions\SaveSequence;

mutates(AppServiceProvider::class);

const PHONE_SCREEN_FAULTS = <<<'JS'
(() => {
    const name = (control) => (control.ariaLabel || control.innerText || control.name || control.type || control.className).trim().slice(0, 40)
    const shown = (selector) => [...document.querySelectorAll(selector)].filter((control) => control.checkVisibility({ visibilityProperty: true, opacityProperty: true }))
    const small = shown('.fi-topbar :is(a, button), .fi-bottom-nav a')
        .filter((control) => control.offsetHeight > 1 && control.offsetHeight < 44 && !(parseFloat(getComputedStyle(control, '::after').height) >= 44))
        .map((control) => `${name(control)} is ${control.offsetHeight}px tall`)
    const zooming = shown('input:not([type=checkbox], [type=radio], [type=hidden], [type=file], [type=color]), textarea, select, .ProseMirror')
        .filter((field) => parseFloat(getComputedStyle(field).fontSize) < 16)
        .map((field) => `${name(field)} has text under 16px`)
    const wide = document.documentElement.scrollWidth - screen.width

    return [...(wide > 0 ? [`scrolls ${wide}px sideways`] : []), ...small, ...zooming].join('; ')
})()
JS;

it('fits every main screen on the narrowest phone', function (): void {
    $this->withVite();

    $user = User::factory()->withWorkspace()->create();
    $workspace = $user->ownedWorkspaces()->first();
    $owned = [$user, $workspace];
    $company = Company::factory()->recycle($owned)->create(['name' => 'Internationale Handelsgesellschaft Donaudampfschifffahrt']);
    $person = People::factory()->recycle($owned)->create();
    Opportunity::factory()->recycle($owned)->create();
    Task::factory()->recycle($owned)->create();
    Note::factory()->recycle($owned)->create();

    $this->actingAs($user);
    $sequence = resolve(SaveSequence::class)->execute($user, null, ['name' => 'Internationale Handelsgesellschaft', 'steps' => [
        ['id' => (string) Str::ulid(), 'kind' => 'email', 'title' => 'Angebot verschicken'],
    ]], 0);
    $page = $this->visit("/app/{$workspace->slug}", ['viewport' => ['width' => 320, 'height' => 568], 'hasTouch' => true, 'isMobile' => true]);
    $faults = [];

    foreach ([
        '', 'records', 'search', 'chats', 'companies', 'people', 'opportunities', 'opportunities/board', 'tasks', 'tasks/board', 'notes',
        "companies/{$company->getKey()}", "people/{$person->getKey()}", 'settings/all', 'settings/profile', 'workspace/members', 'workspace/custom-attributes', 'workspace/activity', 'workspace/email', 'workspace/email/privacy', 'settings/notifications', 'settings/appearance',
        'sequences', "sequences/{$sequence->getKey()}", "sequences/{$sequence->getKey()}?tab=recipients", "sequences/{$sequence->getKey()}?tab=settings",
    ] as $path) {
        $page->navigate(rtrim("/app/{$workspace->slug}/{$path}", '/'))->wait(0.4);
        $faults[$path === '' ? 'home' : $path] = $page->script(PHONE_SCREEN_FAULTS);
    }

    expect(array_filter($faults))->toBe([]);
    $page->assertNoJavaScriptErrors();
});
