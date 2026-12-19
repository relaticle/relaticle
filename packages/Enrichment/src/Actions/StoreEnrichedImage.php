<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Exceptions\SsrfGuardException;
use App\Exceptions\UploadException;
use App\Support\Http\SsrfGuard;
use finfo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileUnacceptableForCollection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

final readonly class StoreEnrichedImage
{
    public const string HOST = 'media.licdn.com';

    private const int MAX_BYTES = 1_048_576;

    private const int TIMEOUT_SECONDS = 10;

    private const array EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private Factory $http) {}

    public function execute(HasMedia $record, string $collection, string $url): ?Media
    {
        $parts = parse_url($url);
        if (preg_match('/[\x00-\x1f\x7f]/', $url) === 1
            || ($parts['scheme'] ?? null) !== 'https'
            || ($parts['host'] ?? null) !== self::HOST
            || isset($parts['port'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || ! str_starts_with((string) ($parts['path'] ?? ''), '/')) {
            return null;
        }

        // Another job may store into the same collection meanwhile, so only this file is ever cleaned up.
        $uuid = (string) Str::uuid();

        try {
            return $this->store($record, $collection, $this->download($url), $uuid);
        } catch (Throwable $error) {
            report($error);
            $record->media()->where('uuid', $uuid)->get()->each->delete();

            return null;
        }
    }

    private function store(HasMedia $record, string $collection, ?string $bytes, string $uuid): ?Media
    {
        $extension = $bytes === null ? null : (self::EXTENSIONS[new finfo(FILEINFO_MIME_TYPE)->buffer($bytes)] ?? null);
        if ($bytes === null || $extension === null) {
            return null;
        }

        $file = sys_get_temp_dir().'/'.Str::uuid().".{$extension}";
        File::put($file, $bytes);

        try {
            return $record->addMedia($file)
                ->usingFileName("{$collection}.{$extension}")
                ->withAttributes(['uuid' => $uuid, ...($record instanceof Model ? ['workspace_id' => $record->getAttribute('workspace_id')] : [])])
                ->toMediaCollection($collection);
        } catch (FileUnacceptableForCollection) {
            return null;
        } finally {
            File::delete($file);
        }
    }

    private function download(string $url): ?string
    {
        try {
            $response = SsrfGuard::guard($this->http->timeout(self::TIMEOUT_SECONDS)->connectTimeout(3))
                ->withOptions(['allow_redirects' => false, 'progress' => $this->abortPastLimit(...)])
                ->get($url);
        } catch (ConnectionException|SsrfGuardException|UploadException) {
            return null;
        }

        $bytes = $response->body();

        return $response->status() === 200 && strlen($bytes) <= self::MAX_BYTES ? $bytes : null;
    }

    private function abortPastLimit(int $downloadTotal, int $downloaded): void
    {
        throw_if(max($downloadTotal, $downloaded) > self::MAX_BYTES, UploadException::tooLarge(self::MAX_BYTES));
    }
}
