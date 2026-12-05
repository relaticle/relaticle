<?php

declare(strict_types=1);

namespace Relaticle\Documentation\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Symfony\Component\Yaml\Yaml;

#[Description('Stamp translated docs pages with the hash of the English body they match')]
#[Signature('docs:stamp-translations
                            {--path=* : Only stamp these pages and the pages under them, such as help/getting-started}
                            {--locale=* : Only stamp these languages}')]
final class StampTranslationsCommand extends Command
{
    public function handle(): int
    {
        $root = (string) config('documentation.content_path');
        $changed = 0;

        foreach ($this->locales() as $locale) {
            foreach ($this->translatedPaths($root, $locale) as $relative) {
                $english = "{$root}/{$relative}.md";

                if (! File::exists($english)) {
                    continue;
                }

                $file = "{$root}/{$locale}/{$relative}.md";
                $raw = File::get($file);
                $stamped = $this->stamp($raw, DocsRepository::sourceHash(File::get($english), $relative), "{$locale}/{$relative}");

                if ($stamped !== $raw) {
                    File::put($file, $stamped);
                    $this->line("{$locale}/{$relative}.md");
                    $changed++;
                }
            }
        }

        $this->info("Stamped {$changed} file(s).");

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function locales(): array
    {
        /** @var list<string> $requested */
        $requested = $this->option('locale');

        return $requested !== [] ? $requested : array_values(array_diff(config('app.available_locales'), ['en']));
    }

    /** @return list<string> */
    private function translatedPaths(string $root, string $locale): array
    {
        /** @var list<string> $filters */
        $filters = $this->option('path');
        $patterns = collect($filters)->flatMap(fn (string $path): array => [trim($path, '/'), trim($path, '/').'/*'])->all();
        $paths = [];

        foreach ([DocUrl::HELP, DocUrl::DOCS] as $area) {
            if (! File::isDirectory("{$root}/{$locale}/{$area}")) {
                continue;
            }

            foreach (File::allFiles("{$root}/{$locale}/{$area}") as $file) {
                $relative = str($file->getPathname())->replace(DIRECTORY_SEPARATOR, '/')->after("{$root}/{$locale}/")->beforeLast('.md')->value();

                if ($file->getExtension() === 'md' && ($patterns === [] || Str::is($patterns, $relative))) {
                    $paths[] = $relative;
                }
            }
        }

        sort($paths);

        return $paths;
    }

    private function stamp(string $raw, string $hash, string $path): string
    {
        DocsRepository::splitFrontMatter($raw, $path);

        [$yaml, $rest] = explode("\n---\n", substr($raw, 4), 2);

        // An all-digit or exponent-shaped hash would parse as a number unquoted.
        $value = is_string(Yaml::parse("source: {$hash}")['source']) ? $hash : "'{$hash}'";
        $lines = explode("\n", $yaml);
        $existing = array_find_key($lines, fn (string $line): bool => str_starts_with($line, 'source:'));

        if ($existing === null) {
            $lines[] = "source: {$value}";
        } else {
            $lines[$existing] = "source: {$value}";
        }

        return "---\n".implode("\n", $lines)."\n---\n".$rest;
    }
}
