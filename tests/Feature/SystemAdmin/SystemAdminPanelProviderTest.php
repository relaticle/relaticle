<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Relaticle\Chat\ChatServiceProvider;
use Relaticle\SystemAdmin\Filament\Pages\Dashboard;
use Relaticle\SystemAdmin\Filament\Resources\CompanyResource;
use Relaticle\SystemAdmin\Filament\Resources\CompanyResource\Pages\ListCompanies as ListSystemAdminCompanies;
use Relaticle\SystemAdmin\Filament\Widgets\InstanceStats;
use Relaticle\SystemAdmin\Models\SystemAdministrator;
use Relaticle\SystemAdmin\SystemAdminPanelProvider;

mutates(SystemAdminPanelProvider::class, ChatServiceProvider::class, Dashboard::class, InstanceStats::class);

it('lets administrators reorder sysadmin table columns', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));

    $table = Table::make(new ListSystemAdminCompanies);

    expect($table->hasReorderableColumns())->toBeTrue();
});

it('lets administrators toggle every sysadmin table column', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));

    $column = TextColumn::make('name');

    expect($column->isToggleable())->toBeTrue();
});

it('leaves customer table columns un-toggleable', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('app'));

    $column = TextColumn::make('name');

    expect($column->isToggleable())->toBeFalse();
});

it('keeps the chat assistant out of the staff panel', function (): void {
    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));

    $this->get(Dashboard::getUrl())
        ->assertOk()
        ->assertDontSee('app.chat.chat-sidebar-nav', false)
        ->assertDontSee('chat:toggle-panel', false)
        ->assertDontSee('RECORD_CHIP_ICONS', false)
        ->assertDontSee(__('Ask :name', ['name' => config('chat.assistant_name')]));
});

it('sends a system administrator from the panel root to the instance dashboard on a self-hosted install', function (): void {
    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));

    $this->get('/sysadmin')->assertRedirect(Dashboard::getUrl());
})->skip(fn (): bool => class_exists('Relaticle\Cloud\CloudServiceProvider'), 'The cloud package serves the panel root.');

it('shows the instance dashboard with counts across every workspace', function (): void {
    $first = User::factory()->withWorkspace()->create();
    $second = User::factory()->withWorkspace()->create();
    Workspace::factory()->create(['user_id' => $first->getKey()]);
    Company::withoutEvents(fn () => Company::factory()->count(4)->for($first->currentWorkspace)->create(['account_owner_id' => $first->getKey()]));
    People::withoutEvents(fn () => People::factory()->count(5)->for($second->currentWorkspace)->create());
    Opportunity::withoutEvents(fn () => Opportunity::factory()->count(6)->for($second->currentWorkspace)->create());
    resolve(CurrentWorkspace::class)->forget();

    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));

    $page = $this->get(Dashboard::getUrl())
        ->assertOk()
        ->assertSeeLivewire(InstanceStats::class)
        ->getContent();
    preg_match_all('/fi-wi-stats-overview-stat-value">\s*(\d+)\s*</', $page, $values);

    expect($values[1])->toBe(['2', '3', '4', '5', '6']);
});

it('shows the staff panel the companies of every workspace', function (): void {
    $first = User::factory()->withWorkspace()->create();
    $second = User::factory()->withWorkspace()->create();
    Company::withoutEvents(function () use ($first, $second): void {
        Company::factory()->for($first->currentWorkspace)->create(['name' => 'Northwind Traders', 'creator_id' => $first->getKey()]);
        Company::factory()->for($second->currentWorkspace)->create(['name' => 'Fabrikam Freight', 'creator_id' => $second->getKey()]);
    });
    resolve(CurrentWorkspace::class)->forget();

    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));

    $this->get(CompanyResource::getUrl('index'))
        ->assertOk()
        ->assertSee('Northwind Traders')
        ->assertSee('Fabrikam Freight');
});

it('keeps showing every workspace when the staff companies table updates', function (): void {
    $owner = User::factory()->withWorkspace()->create();
    Company::withoutEvents(fn (): Company => Company::factory()->for($owner->currentWorkspace)->create([
        'name' => 'Northwind Traders',
        'creator_id' => $owner->getKey(),
    ]));
    resolve(CurrentWorkspace::class)->forget();

    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));

    $page = $this->get(CompanyResource::getUrl('index'))->assertOk()->getContent();
    preg_match('/wire:snapshot="([^"]+)"[^>]*wire:name="[^"]*ListCompanies"/', $page, $matches);
    app()->forgetScopedInstances();
    Filament::clearResolvedInstances();

    $this->withHeader('X-Livewire', '1')->postJson(route('default-livewire.update'), ['components' => [[
        'snapshot' => html_entity_decode($matches[1]),
        'updates' => [],
        'calls' => [['path' => '', 'method' => 'sortTable', 'params' => ['name']]],
    ]]])
        ->assertOk()
        ->assertSee('Northwind Traders');
});

it('gives the websocket client to the app panel only', function (): void {
    expect(Filament::getPanel('app')->hasBroadcasting())->toBeTrue()
        ->and(Filament::getPanel('sysadmin')->hasBroadcasting())->toBeFalse();
});

it('ends a staff session 24 hours after sign-in when the panel is served from a path', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));
    $instance = Dashboard::getUrl();
    $this->get($instance)->assertOk();

    foreach (range(1, 47) as $ignored) {
        $this->travelTo(now()->addMinutes(30));
        $this->get($instance)->assertOk();
    }

    $this->travelTo(now()->addMinutes(29));
    $this->get($instance)->assertOk();

    $this->travelTo(now()->addMinutes(2));
    $this->get($instance)->assertRedirect(Filament::getPanel('sysadmin')->getLoginUrl());

    $this->assertGuest('sysadmin');
});

it('ends a staff session after 60 idle minutes when the panel is served from a path', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));
    $instance = Dashboard::getUrl();
    $this->get($instance)->assertOk();

    $this->travelTo(now()->addMinutes(59));
    $this->get($instance)->assertOk();

    $this->travelTo(now()->addMinutes(61));
    $this->get($instance)->assertRedirect(Filament::getPanel('sysadmin')->getLoginUrl());
});

it('refuses a staff Livewire update 24 hours after sign-in when the panel is served from a path', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $this->actingAs(SystemAdministrator::factory()->create(), 'sysadmin');
    Filament::setCurrentPanel(Filament::getPanel('sysadmin'));
    $page = $this->get(Dashboard::getUrl())->assertOk()->getContent();
    preg_match_all('/wire:snapshot="([^"]+)"/', $page, $matches);
    $snapshot = collect($matches[1])
        ->map(fn (string $value): string => html_entity_decode($value, ENT_QUOTES))
        ->first(fn (string $value): bool => str_contains(json_decode($value, true, flags: JSON_THROW_ON_ERROR)['memo']['name'], '\\Pages\\Dashboard'));
    app()->forgetScopedInstances();
    $refresh = function () use ($snapshot) {
        app('livewire')->flushState();

        return $this->withHeader('X-Livewire', '1')->postJson(route('default-livewire.update'), ['components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => '$refresh', 'params' => []]],
        ]]]);
    };

    foreach (range(1, 47) as $ignored) {
        $this->travelTo(now()->addMinutes(30));
        $refresh()->assertOk();
    }

    $this->travelTo(now()->addMinutes(31));
    $refresh()->assertStatus(419);

    $this->assertGuest('sysadmin');
});
