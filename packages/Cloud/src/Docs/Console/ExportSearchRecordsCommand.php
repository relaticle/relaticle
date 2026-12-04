<?php

declare(strict_types=1);

namespace Relaticle\Cloud\Docs\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Relaticle\Documentation\Http\Controllers\OpenApiSpecController;
use Relaticle\Documentation\Support\BuildSearchIndex;
use Relaticle\Documentation\Support\DocUrl;
use Symfony\Component\Yaml\Yaml;

/**
 * @phpstan-type SearchRecord array{url: string, content: string, language: string, meta: array{title: string, section: string, crumb: string}, filters: array{area: list<string>}}
 */
#[Description('Write the docs search records the Pagefind index is built from, one file per locale')]
#[Signature('docs:search-records {--path=storage/app/docs-search : The directory the records files are written to}')]
final class ExportSearchRecordsCommand extends Command
{
    private const string API_AREA = 'api';

    private const string API_LOCALE = 'en';

    private const array HTTP_METHODS = ['get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace'];

    public function handle(BuildSearchIndex $index): int
    {
        $path = $this->outputPath();

        File::ensureDirectoryExists($path);
        File::delete(File::glob("{$path}/records-*.json"));

        foreach (config()->array('app.available_locales') as $locale) {
            $records = [
                ...$this->sectionRecords($index, $locale),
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
    private function sectionRecords(BuildSearchIndex $index, string $locale): array
    {
        return array_map(fn (array $record): array => [
            'url' => $this->rootRelative($record['url']),
            'content' => $record['content'],
            'language' => $locale,
            'meta' => ['title' => $record['title'], 'section' => $record['section'], 'crumb' => $record['crumb']],
            'filters' => ['area' => [Str::before($record['path'], '/')]],
        ], $index($locale, withCode: true)['records']);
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

        $records = [];

        /** @var array<string, array<string, mixed>> $paths */
        $paths = Yaml::parse($yaml)['paths'] ?? [];

        foreach ($paths as $path => $item) {
            foreach (array_intersect_key($item, array_flip(self::HTTP_METHODS)) as $method => $operation) {
                $records[] = $this->operationRecord((string) $path, (string) $method, $operation, $item['parameters'] ?? []);
            }
        }

        return $records;
    }

    /**
     * @param  array<string, mixed>  $operation
     * @param  list<array{name?: string}>  $sharedParameters
     * @return SearchRecord
     */
    private function operationRecord(string $path, string $method, array $operation, array $sharedParameters): array
    {
        $tag = $operation['tags'][0] ?? null;
        $endpoint = Str::upper($method)." {$path}";
        $slug = Str::slug("{$method} ".str_replace('/', ' ', $path));

        return [
            'url' => config()->string('documentation.api_reference.url').'#'.($tag === null ? $slug : 'tag/'.Str::slug($tag)."/{$slug}"),
            'content' => trim(implode(' ', [
                preg_replace('/[`*]/', '', (string) ($operation['description'] ?? '')),
                $endpoint,
                ...$this->parameterNames($operation, $sharedParameters),
            ])),
            'language' => self::API_LOCALE,
            'meta' => [
                'title' => $tag ?? __('cloud::docs.tabs.api'),
                'section' => filled($operation['summary'] ?? null) ? $operation['summary'] : $endpoint,
                'crumb' => __('cloud::docs.tabs.api'),
            ],
            'filters' => ['area' => [self::API_AREA]],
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
