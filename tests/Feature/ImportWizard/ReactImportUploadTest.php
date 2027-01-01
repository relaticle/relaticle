<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Relaticle\ImportWizard\Actions\LoadImportFile;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Exceptions\ImportStoreException;
use Relaticle\ImportWizard\Http\Controllers\ImportFileController;
use Relaticle\ImportWizard\Http\Requests\ImportFileRequest;
use Relaticle\ImportWizard\Http\ViewModels\ImportViewModel;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\ImportFileLoader;

mutates(ImportFileController::class, ImportFileRequest::class, LoadImportFile::class, ImportFileLoader::class, ImportViewModel::class);

beforeEach(function (): void {
    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    $this->actingAs($this->user);

    $this->home = "/app/{$this->workspace->slug}";
    $this->upload = fn (string $content, string $name = 'people.csv'): TestResponse => $this->postJson(
        "{$this->home}/frame/imports/people",
        ['file' => UploadedFile::fake()->createWithContent($name, $content)],
    );
    $this->speaks = fn (string $locale): bool => $this->user->forceFill(['locale' => $locale])->save();
    $this->rows = fn (Import $import): array => ImportStore::forRead($import->id)->query()->orderBy('row_number')->get()->map(fn (object $row): array => $row->raw_data->all())->all();
});

afterEach(function (): void {
    Import::query()->pluck('id')->each(ImportStore::delete(...));
});

it('states the row limit in the grouping of the language of the member', function (): void {
    ($this->speaks)('de');
    config(['import-wizard.max_rows' => 12345]);

    $this->get("{$this->home}/people/import")->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->component('Imports/Wizard')
        ->where('strings.upload.limits', fn (string $limits): bool => str_contains($limits, 'Max. 12.345 Zeilen')));
});

it('says what is wrong with a file in the language of the member', function (string $content, string $problem): void {
    ($this->speaks)('de');
    config(['import-wizard.max_rows' => 1234]);

    ($this->upload)($content)->assertUnprocessable()->assertJsonPath('errors.file.0', $problem);

    expect(Import::query()->count())->toBe(0);
})->with([
    'too many rows' => ["Name\n".implode("\n", array_fill(0, 1235, 'Ada'))."\n", 'Maximal 1.234 Zeilen sind erlaubt.'],
    'empty' => ['', 'Die CSV-Datei ist leer'],
]);

it('refuses a file that is no CSV and keeps nothing of it', function (Closure $file): void {
    $this->postJson("{$this->home}/frame/imports/people", ['file' => $file()])
        ->assertUnprocessable()
        ->assertJsonPath('errors.file.0', 'Only .csv files are supported. Export your spreadsheet as CSV and upload it again.');

    expect(Import::query()->count())->toBe(0);
})->with([
    'a pdf' => [fn (): UploadedFile => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf')],
    'a zip renamed to csv' => [function (): UploadedFile {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types/>');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent('renamed.csv', $bytes);
    }],
]);

it('says what is wrong with the rows of a file and keeps nothing of it', function (string $content, string $problem): void {
    Exceptions::fake();

    ($this->upload)($content)->assertUnprocessable()->assertJsonPath('errors.file.0', $problem);

    expect(Import::query()->count())->toBe(0);
    Exceptions::assertNothingReported();
})->with([
    'empty' => ['', 'CSV file is empty'],
    'column names only' => ["Name,Email,Phone\n", 'The first row is read as column names, and this file has no rows below it. Add one record per row, then upload the file again.'],
    'one record without column names' => ["Ada Lovelace,ada@example.test\n", 'The first row is read as column names, and this file has no rows below it. Add one record per row, then upload the file again.'],
    'blank rows below the column names' => ["Name,Email\n,\n\n", 'The first row is read as column names, and this file has no rows below it. Add one record per row, then upload the file again.'],
    'a row that is not utf-8' => ["Full Name,Email\nAda,ada@test.com\nJos\xE9 Mu\xF1oz,jose@test.com\nGrace,grace@test.com\n", 'Row 3 is not UTF-8 text. In Excel, choose File > Save As > CSV UTF-8, then upload the file again.'],
    'an empty line before a row that is not utf-8' => ["Full Name,Email\nAda,a@x.com\n\nJos\xE9,j@x.com\n", 'Row 4 is not UTF-8 text. In Excel, choose File > Save As > CSV UTF-8, then upload the file again.'],
    'a blank row before a row that is not utf-8' => ["Full Name,Email\nAda,ada@test.com\n,\nJos\xE9,jose@test.com\n", 'Row 4 is not UTF-8 text. In Excel, choose File > Save As > CSV UTF-8, then upload the file again.'],
]);

it('names a column without a name by its place', function (): void {
    ($this->upload)("Name,,Email\nJohn,value,john@test.com\n")->assertCreated()->assertJsonPath('columns', ['Name', 'Column_2', 'Email']);
});

it('keeps the rows of a file as they are written, short rows, accents and other scripts included', function (): void {
    $answer = ($this->upload)("Full Name,Email,Phone\nJosé Núñez,jose@test.com\nمحمد العمري,mohammed@test.com,555\n")->assertCreated();
    $import = Import::query()->findOrFail($answer->json('id'));

    expect($answer->json('rowCount'))->toBe('2')
        ->and($import)->status->toBe(ImportStatus::Mapping)->total_rows->toBe(2)->headers->toBe(['Full Name', 'Email', 'Phone'])
        ->and(($this->rows)($import))->toBe([
            ['Full Name' => 'José Núñez', 'Email' => 'jose@test.com', 'Phone' => ''],
            ['Full Name' => 'محمد العمري', 'Email' => 'mohammed@test.com', 'Phone' => '555'],
        ]);
});

it('leaves out blank rows and reads a byte order mark and windows line ends', function (): void {
    $answer = ($this->upload)("\xEF\xBB\xBFName,Email\r\n\r\n,\r\n  ,  \r\nAda,ada@test.com\r\n,,\r\n")->assertCreated();

    expect($answer->json('rowCount'))->toBe('1')
        ->and($answer->json('columns'))->toBe(['Name', 'Email'])
        ->and(($this->rows)(Import::query()->findOrFail($answer->json('id'))))->toBe([['Name' => 'Ada', 'Email' => 'ada@test.com']]);
});

describe('on a remote store disk', function (): void {
    beforeEach(function (): void {
        useRemoteImportStore();
    });

    it('keeps the uploaded rows on the store disk and nothing under storage', function (): void {
        $import = Import::query()->findOrFail(($this->upload)("Name,Email\nAda,ada@example.com\nGrace,grace@example.com\n")->assertCreated()->json('id'));

        Storage::disk('s3')->assertExists("imports/{$import->id}.sqlite");

        expect(File::exists(config('import-wizard.storage_path')."/{$import->id}"))->toBeFalse()
            ->and(ImportStore::forRead($import->id)?->query()->count())->toBe(2);
    });

    it('removes the remote file and the import when the upload to the store disk fails', function (): void {
        Exceptions::fake();
        $fake = Storage::disk('s3');
        Storage::set('s3', new class($fake->getDriver(), $fake->getAdapter(), $fake->getConfig()) extends FilesystemAdapter
        {
            public function writeStream(mixed $path, mixed $resource, array $options = []): bool
            {
                return false;
            }
        });

        ($this->upload)("Name\nAda\n")->assertUnprocessable()->assertJsonPath('errors.file.0', 'Unable to process this file. Please check the format and try again.');

        Exceptions::assertReported(ImportStoreException::class);
        expect(Import::query()->exists())->toBeFalse()
            ->and(Storage::disk('s3')->allFiles('imports'))->toBe([]);
    });
});
