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
use Throwable;

final readonly class StoreEnrichedImage
{
    public const string HOST = 'media.licdn.com';

    private const int MAX_BYTES = 1_048_576;

    private const int TIMEOUT_SECONDS = 10;

    private const array EXTENSIONS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    public function __construct(private Factory $http) {}

    public function execute(HasMedia $record, string $collection, string $url): bool
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? null) !== 'https' || ($parts['host'] ?? null) !== self::HOST || isset($parts['port']) || isset($parts['user'])) {
            return false;
        }

        $before = $record->media()->where('collection_name', $collection)->pluck('id')->all();

        try {
            return $this->store($record, $collection, $this->download($url));
        } catch (Throwable $error) {
            report($error);
            $record->media()->where('collection_name', $collection)->whereKeyNot($before)->get()->each->delete();

            return false;
        }
    }

    private function store(HasMedia $record, string $collection, ?string $bytes): bool
    {
        $extension = $bytes === null ? null : (self::EXTENSIONS[new finfo(FILEINFO_MIME_TYPE)->buffer($bytes)] ?? null);
        if ($bytes === null || $extension === null) {
            return false;
        }

        $file = sys_get_temp_dir().'/'.Str::uuid().".{$extension}";
        File::put($file, $bytes);

        try {
            $record->addMedia($file)
                ->usingFileName("{$collection}.{$extension}")
                ->withAttributes($record instanceof Model ? ['workspace_id' => $record->getAttribute('workspace_id')] : [])
                ->toMediaCollection($collection);
        } catch (FileUnacceptableForCollection) {
            return false;
        } finally {
            File::delete($file);
        }

        return true;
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
