<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Relaticle\ImportWizard\Actions\DeleteImport;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Exceptions\ImportStoreException;
use Relaticle\ImportWizard\Http\Controllers\ImportController;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;

mutates(ImportStore::class, ImportController::class, DeleteImport::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->stored = function (): ImportStore {
        $import = Import::factory()->recycle($this->user)->create([
            'workspace_id' => $this->workspace->getKey(),
            'entity_type' => ImportEntityType::People,
            'status' => ImportStatus::Reviewing,
            'total_rows' => 1,
            'headers' => ['Name', 'Email'],
            'column_mappings' => [ColumnData::toField('Name', 'name')->toArray()],
        ]);
        $store = ImportStore::create($import->id);
        $store->query()->insert(['row_number' => 2, 'raw_data' => json_encode(['Name' => 'John', 'Email' => 'john@test.com'])]);

        return $store;
    };
});

afterEach(function (): void {
    Import::query()->pluck('id')->each(ImportStore::delete(...));
});

it('rejects path traversal store ids', function (string $maliciousId): void {
    expect(ImportStore::forRead($maliciousId))->toBeNull()
        ->and(ImportStore::forExecution($maliciousId, 'execute:owner'))->toBeNull()
        ->and(fn (): mixed => ImportStore::withWriteLock($maliciousId, fn (): null => null))->toThrow(ImportStoreException::class);
})->with([
    '../../etc/passwd',
    '../../../secret',
    'valid-but-has-slashes/nested',
    '',
    'short',
    str_repeat('A', 27),
]);

describe('on a remote store disk', function (): void {
    beforeEach(function (): void {
        useRemoteImportStore();
    });

    it('removes the remote file and this replica read copy when the import is thrown away', function (): void {
        $store = ($this->stored)();
        $store->persist();
        $store->close();
        $readCache = config('import-wizard.store.read_cache_path')."/{$store->id()}";

        ImportStore::forRead($store->id())?->close();
        expect(File::isDirectory($readCache))->toBeTrue();

        $this->delete("/app/{$this->workspace->slug}/frame/imports/{$store->id()}")->assertRedirect("/app/{$this->workspace->slug}/people/import");

        Storage::disk('s3')->assertMissing("imports/{$store->id()}.sqlite");

        expect(File::isDirectory($readCache))->toBeFalse()
            ->and(ImportStore::forRead($store->id()))->toBeNull()
            ->and(Import::query()->count())->toBe(0);
    });

    it('rejects path traversal ids on the write paths', function (): void {
        expect(ImportStore::forExecution('../../etc/passwd', 'execute:owner'))->toBeNull()
            ->and(fn (): mixed => ImportStore::withWriteLock('../../etc/passwd', fn (): null => null))->toThrow(ImportStoreException::class);
    });

    it('drops the connection config of a read copy when it closes', function (): void {
        $store = ($this->stored)();
        $store->persist();
        $store->close();

        ImportStore::forRead($store->id())?->close();

        expect(collect(array_keys((array) config('database.connections')))->filter(fn (string $name): bool => str_starts_with($name, "import_read_{$store->id()}_")))->toBeEmpty();
    });

    it('prunes read copies of other imports that sat unused for a day', function (): void {
        $store = ($this->stored)();
        $store->persist();
        $store->close();
        $readCache = config('import-wizard.store.read_cache_path');
        $stale = "{$readCache}/".Str::ulid();
        $recent = "{$readCache}/".Str::ulid();
        File::ensureDirectoryExists($stale);
        File::ensureDirectoryExists($recent);
        touch($stale, now()->subHours(25)->getTimestamp());
        touch($recent, now()->subHours(23)->getTimestamp());
        clearstatcache();

        ImportStore::forRead($store->id())?->close();

        expect(File::isDirectory($stale))->toBeFalse()
            ->and(File::isDirectory($recent))->toBeTrue()
            ->and(File::isDirectory("{$readCache}/{$store->id()}"))->toBeTrue();

        File::deleteDirectory($recent);
    });
});
