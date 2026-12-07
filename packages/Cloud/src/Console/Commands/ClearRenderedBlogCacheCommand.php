<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Relaticle\Ink\Models\Post;

#[Signature('blog:clear-rendered-cache')]
#[Description('Forget the cached HTML of every blog post so the next view renders it again')]
final class ClearRenderedBlogCacheCommand extends Command
{
    public function handle(): int
    {
        $forgotten = 0;
        foreach (Post::query()->withoutGlobalScopes()->select('id')->toBase()->lazyById() as $post) {
            Cache::forget("post-rendered:{$post->id}");
            $forgotten++;
        }

        $this->info("Forgot the rendered HTML of {$forgotten} posts.");

        return self::SUCCESS;
    }
}
