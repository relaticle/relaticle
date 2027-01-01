<?php

declare(strict_types=1);

use App\Enums\PhoneTab;
use App\Models\User;
use App\Web\Frame\Presenters\PageFrame;
use App\Web\Search\Controllers\SearchPageController;

mutates(PhoneTab::class, PageFrame::class, SearchPageController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->actingAs($this->user);
    $this->workspace = $this->user->currentWorkspace;
});

it('marks the tab a page belongs to as current', function (string $path, string $tab): void {
    $tabs = $this->get("/app/{$this->workspace->slug}{$path}")->assertOk()->inertiaProps('frame.tabs');

    expect(array_column($tabs, 'label'))->toBe(['Home', 'Records', 'Search', 'Tasks', 'Rela'])
        ->and(array_column(array_filter($tabs, fn (array $link): bool => $link['isActive']), 'label'))->toBe([$tab]);
})->with([
    'the dashboard' => ['', 'Home'],
    'the records page' => ['/records', 'Records'],
    'a record list' => ['/companies', 'Records'],
    'a page beneath a record list' => ['/companies/import', 'Records'],
    'search' => ['/search', 'Search'],
    'tasks' => ['/tasks', 'Tasks'],
    'settings' => ['/settings/profile', 'Home'],
]);

it('offers the search to the assistant', function (): void {
    $page = $this->get(route('app.search', $this->workspace).'?q=Halden')->assertOk();

    expect($page->inertiaProps('chatUrl'))->toBe(route('app.home', $this->workspace).'/chats')
        ->and($page->inertiaProps('strings.assistant'))->toBe(config('chat.assistant_name'))
        ->and($page->inertiaProps('strings.phone.ask'))->toBe(__('filament/panel.phone.ask'));
});
