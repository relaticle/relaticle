<?php

declare(strict_types=1);

use App\Models\User;
use App\Web\Records\Controllers\RecordPageController;
use Relaticle\ImportWizard\Filament\Pages\ImportCompanies;
use Relaticle\ImportWizard\Filament\Pages\ImportNotes;
use Relaticle\ImportWizard\Filament\Pages\ImportOpportunities;
use Relaticle\ImportWizard\Filament\Pages\ImportPeople;
use Relaticle\ImportWizard\Filament\Pages\ImportTasks;
use Relaticle\ImportWizard\Http\Controllers\ImportController;
use Symfony\Component\DomCrawler\Crawler;

mutates(ImportController::class, RecordPageController::class);

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalWorkspace()->create();
    $this->actingAs($this->user);
});

dataset('import pages', [
    'companies' => [ImportCompanies::class, 'Companies'],
    'people' => [ImportPeople::class, 'People'],
    'opportunities' => [ImportOpportunities::class, 'Opportunities'],
    'tasks' => [ImportTasks::class, 'Tasks'],
    'notes' => [ImportNotes::class, 'Notes'],
]);

it('keeps the :dataset sidebar item active while importing', function (string $page, string $label): void {
    $html = $this->get($page::getUrl())->assertOk()->getContent();

    $active = new Crawler($html)
        ->filter('.fi-sidebar-item.fi-active')
        ->each(fn (Crawler $item): string => trim($item->text()));

    expect($active)->toBe([$label]);
})->with('import pages');

it('titles the :dataset import page under a link back to its list', function (string $page, string $label): void {
    $html = $this->get($page::getUrl())->assertOk()->getContent();

    $heading = new Crawler($html)->filter('[data-page-heading]');
    $trail = $heading->filter('.fi-record-breadcrumb-link');

    expect($trail->attr('href'))->toBe($page::getResourceClass()::getUrl('index'))
        ->and(trim($trail->text()))->toBe($label)
        ->and(trim($heading->filter('.fi-topbar-page-title')->text()))->toBe('Import');
})->with('import pages');
