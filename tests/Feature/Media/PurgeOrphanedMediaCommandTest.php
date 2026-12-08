<?php

declare(strict_types=1);

use App\Console\Commands\PurgeOrphanedMediaCommand;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

mutates(PurgeOrphanedMediaCommand::class);

beforeEach(function (): void {
    Storage::fake('public');

    $workspace = User::factory()->withPersonalWorkspace()->create()->personalWorkspace();
    $otherWorkspace = User::factory()->withPersonalWorkspace()->create()->personalWorkspace();

    $logo = fn (Company $company): Media => $company->addMediaFromString(onePixelPng())->usingFileName('logo.png')->toMediaCollection(Company::LOGO_MEDIA_COLLECTION);

    $this->keptLogo = $logo(Company::factory()->create(['workspace_id' => $workspace->getKey()]));
    $this->otherWorkspaceLogo = $logo(Company::factory()->create(['workspace_id' => $otherWorkspace->getKey()]));

    $trashed = Company::factory()->create(['workspace_id' => $workspace->getKey()]);
    $this->trashedLogo = $logo($trashed);
    $trashed->delete();

    $gone = Company::factory()->create(['workspace_id' => $workspace->getKey()]);
    $this->orphanedLogo = $logo($gone);
    DB::table('companies')->where('id', $gone->getKey())->delete();
});

it('reports media whose owner is gone without touching it by default', function (): void {
    $this->artisan('media:purge-orphaned')
        ->expectsOutputToContain('1 orphaned media item(s) would be removed')
        ->assertSuccessful();

    expect($this->orphanedLogo->fresh())->not->toBeNull();
    Storage::disk('public')->assertExists($this->orphanedLogo->getPathRelativeToRoot());
});

it('removes only media whose owner is gone, with its file, and keeps soft-deleted and other-workspace owners', function (): void {
    $this->artisan('media:purge-orphaned --force')
        ->expectsOutputToContain('1 orphaned media item(s) removed.')
        ->assertSuccessful();

    expect($this->orphanedLogo->fresh())->toBeNull()
        ->and($this->keptLogo->fresh())->not->toBeNull()
        ->and($this->trashedLogo->fresh())->not->toBeNull()
        ->and($this->otherWorkspaceLogo->fresh())->not->toBeNull();
    Storage::disk('public')->assertMissing($this->orphanedLogo->getPathRelativeToRoot());
    Storage::disk('public')->assertExists($this->keptLogo->getPathRelativeToRoot());
});
