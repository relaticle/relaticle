<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Relaticle\Cloud\Marketing\Support\LocalizedUrl;
use Relaticle\Documentation\Http\Controllers\OpenApiSpecController;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocPage;
use Relaticle\Documentation\Support\DocsRepository;
use Relaticle\Documentation\Support\DocUrl;
use Symfony\Component\Yaml\Yaml;

/**
 * @phpstan-type SearchSection array{anchor: string, title: string, content: string}
 * @phpstan-type SearchRecord array{url: string, language: string, meta: array{title: string, crumb: string, topic: string}, filters: array{area: list<string>}, sections: list<SearchSection>}
 */
#[Description('Write the docs search records the Pagefind index is built from, one file per locale')]
#[Signature('docs:search-records {--path=storage/app/docs-search : The directory the records files are written to}')]
final class ExportSearchRecordsCommand extends Command
{
    private const string API_AREA = 'api';

    private const string API_LOCALE = 'en';

    private const array HTTP_METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'];

    public function handle(BuildSearchIndex $index, DocsRepository $repository): int
    {
        $path = $this->outputPath();

        File::ensureDirectoryExists($path);
        File::delete(File::glob("{$path}/records-*.json"));

        foreach (LocalizedUrl::locales() as $locale) {
            $records = [
                ...$this->pageRecords($index, $repository, $locale),
                ...($locale === self::API_LOCALE ? $this->operationRecords() : []),
            ];

            File::put("{$path}/records-{$locale}.json", json_encode($records, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n");

            $this->components->info(sprintf('%s: %d records', $locale, count($records)));
        }

        return self::SUCCESS;
    }

    private function outputPath(): string
    {
        $path = (string) $this->option('path');

        return str_starts_with($path, '/') ? $path : base_path($path);
    }

    /** @return list<SearchRecord> */
    private function pageRecords(BuildSearchIndex $index, DocsRepository $repository, string $locale): array
    {
        $pages = [];

        foreach ($index($locale, withCode: true)['records'] as $section) {
            $pages[$section['path']] ??= [
                'url' => $this->rootRelative(Str::before($section['url'], '#')),
                'language' => $locale,
                'meta' => ['title' => $section['title'], 'crumb' => $section['crumb'], 'topic' => $this->topic($repository, $section['path'], $locale)],
                'filters' => ['area' => [Str::before($section['path'], '/')]],
                'sections' => [],
            ];

            $pages[$section['path']]['sections'][] = ['anchor' => $section['anchor'], 'title' => $section['section'], 'content' => $section['content']];
        }

        return array_values($pages);
    }

    // A page that never repeats its category's words, such as "CSV" on an import page, still matches them.
    private function topic(DocsRepository $repository, string $path, string $locale): string
    {
        $page = $repository->find($path, $locale);

        return $page instanceof DocPage
            ? $repository->findCategory("{$page->area}/{$page->category}", $locale)->description ?? ''
            : '';
    }

    private function rootRelative(string $url): string
    {
        return Str::replaceStart(DocUrl::root(), '', $url);
    }

    /** @return list<SearchRecord> */
    private function operationRecords(): array
    {
        $yaml = OpenApiSpecController::specYaml();

        if ($yaml === null) {
            return [];
        }

        $sections = [];

        /** @var array<string, array<string, mixed>> $paths */
        $paths = Yaml::parse($yaml)['paths'] ?? [];

        foreach ($paths as $path => $item) {
            foreach (array_intersect_key($item, array_flip(self::HTTP_METHODS)) as $method => $operation) {
                $sections[(string) ($operation['tags'][0] ?? '')][] = $this->operationSection((string) $path, (string) $method, $operation, $item['parameters'] ?? []);
            }
        }

        return array_map($this->tagRecord(...), array_map(strval(...), array_keys($sections)), array_values($sections));
    }

    /**
     * @param  list<SearchSection>  $sections
     * @return SearchRecord
     */
    private function tagRecord(string $tag, array $sections): array
    {
        $api = __('cloud::docs.tabs.api');

        return [
            'url' => config()->string('documentation.api_reference.url').($tag === '' ? '' : '#tag/'.Str::slug($tag)),
            'language' => self::API_LOCALE,
            'meta' => ['title' => $tag === '' ? $api : $tag, 'crumb' => $api, 'topic' => ''],
            'filters' => ['area' => [self::API_AREA]],
            'sections' => $sections,
        ];
    }

    /**
     * @param  array<string, mixed>  $operation
     * @param  list<array{name?: string}>  $sharedParameters
     * @return SearchSection
     */
    private function operationSection(string $path, string $method, array $operation, array $sharedParameters): array
    {
        $tag = $operation['tags'][0] ?? null;
        $endpoint = Str::upper($method)." {$path}";
        $slug = Str::slug("{$method} ".str_replace('/', ' ', $path));

        return [
            'anchor' => $tag === null ? $slug : 'tag/'.Str::slug($tag)."/{$slug}",
            'title' => filled($operation['summary'] ?? null) ? $operation['summary'] : $endpoint,
            'content' => trim(implode(' ', [
                preg_replace('/[`*]/', '', (string) ($operation['description'] ?? '')),
                $endpoint,
                ...$this->parameterNames($operation, $sharedParameters),
            ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $operation
     * @param  list<array{name?: string}>  $sharedParameters
     * @return list<string>
     */
    private function parameterNames(array $operation, array $sharedParameters): array
    {
        $parameters = array_column([...$sharedParameters, ...($operation['parameters'] ?? [])], 'name');
        $body = array_keys($operation['requestBody']['content']['application/json']['schema']['properties'] ?? []);

        return array_values(array_unique(array_map(strval(...), [...$parameters, ...$body])));
    }
}
