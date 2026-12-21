<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Container\Container;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Relaticle\Cloud\Blog\BlogMcpStreams;
use Relaticle\Cloud\Blog\LocalStdioTransport;
use Relaticle\Ink\Mcp\BlogServer;
use Relaticle\SystemAdmin\Enums\SystemAdministratorRole;
use Relaticle\SystemAdmin\Models\SystemAdministrator;
use RuntimeException;

#[Description('Serve the blog MCP server over stdio as the super administrator')]
#[Signature('blog:mcp
    {--upload-url : Print a signed URL that takes one image upload for a later --attach, then exit}
    {--attach= : Send the image uploaded to this path as the data of the upload-image-tool call on the standard input}')]
final class BlogMcpCommand extends Command
{
    private const string INCOMING = 'ink-incoming';

    public function handle(Container $container, BlogMcpStreams $streams): int
    {
        $administrators = SystemAdministrator::query()
            ->where('role', SystemAdministratorRole::SuperAdministrator)
            ->limit(2)
            ->get();

        if ($administrators->count() !== 1) {
            $this->getOutput()->getErrorStyle()->writeln(
                "blog:mcp needs exactly one super administrator, found {$administrators->count()}."
            );

            return self::FAILURE;
        }

        if ($this->option('upload-url')) {
            $path = self::INCOMING.'/'.Str::ulid();
            $upload = $this->disk()->temporaryUploadUrl($path, now()->addMinutes(10));
            fwrite($streams->output, json_encode(['path' => $path, ...$upload]).PHP_EOL);

            return self::SUCCESS;
        }

        $attachment = $this->option('attach');
        $input = is_string($attachment) ? $this->attach($streams->input, $attachment) : $streams->input;

        if ($input === null) {
            $this->getOutput()->getErrorStyle()->writeln('blog:mcp has no uploaded image at that path for an upload-image-tool call.');

            return self::FAILURE;
        }

        $administratorId = $administrators->first()->getKey();
        $guard = Auth::guard(config('ink.mcp.guard'));
        $actAsAdministrator = function () use ($administratorId, $guard): void {
            $administrator = SystemAdministrator::query()->whereKey($administratorId)->first();

            if ($administrator === null) {
                $guard->forgetUser();

                return;
            }

            $guard->setUser($administrator->withAccessToken(new PersonalAccessToken(['abilities' => ['*']])));
        };

        $actAsAdministrator();

        $transport = new LocalStdioTransport($actAsAdministrator, $input, $streams->output);
        $container->make(BlogServer::class, ['transport' => $transport])->start();
        $transport->run();

        return self::SUCCESS;
    }

    /**
     * @param  resource  $input
     * @return resource|null
     */
    private function attach(mixed $input, string $path): mixed
    {
        $disk = $this->disk();

        if (! Str::isUlid(Str::chopStart($path, self::INCOMING.'/')) || ! $disk->exists($path)) {
            return null;
        }

        $message = json_decode((string) stream_get_contents($input), true);

        if (! is_array($message) || data_get($message, 'params.name') !== 'upload-image-tool') {
            return null;
        }

        data_set($message, 'params.arguments.data', base64_encode((string) $disk->get($path)));
        $disk->delete($path);

        $attached = fopen('php://memory', 'w+');

        throw_if($attached === false, RuntimeException::class, 'blog:mcp could not open a memory stream.');

        fwrite($attached, json_encode($message).PHP_EOL);
        rewind($attached);

        return $attached;
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk(config('ink.uploads.disk', 'public'));
    }
}
