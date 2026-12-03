<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Features\EmailIntegration;
use App\Support\Locales;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Number;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Docs\Facts\CloudFacts;
use Relaticle\Documentation\Facts\CoreFacts;
use Relaticle\Documentation\Facts\DocFacts;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Yaml\Yaml;

mutates(CloudFacts::class);

beforeEach(function (): void {
    $this->contentFiles = collect(File::allFiles(config('documentation.content_path')))
        ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'md')
        ->values()
        ->all();
});

it('replaces the core API limits with a per-plan table', function (): void {
    $limits = app(DocFacts::class)->expand('{{ fact:api.limits }}');

    expect($limits)
        ->toContain('| '.Plan::Pro->marketingLabel().' | 600 | 300 | 60 |')
        ->toContain('| '.Plan::Scale->marketingLabel().' | '.Number::format(Plan::Scale->apiLimits()['workspace']).' |')
        ->toContain('| '.Plan::Enterprise->marketingLabel().' | '.__('cloud::billing.allowance.agreed').' |')
        ->not->toContain(__('Requests per workspace'))
        ->not->toContain(Plan::Free->marketingLabel());
});

it('renders each sold plan with the prices and allowances the plan owns', function (): void {
    Feature::define(EmailIntegration::class, true);
    Feature::purge(EmailIntegration::class);
    $facts = app(DocFacts::class);
    $pro = Plan::Pro;

    expect($facts->expand('{{ fact:plans.table }}'))
        ->toContain(implode(' | ', [
            '| '.$pro->marketingLabel(),
            __('cloud::docs.facts.a_month', ['price' => '$'.$pro->monthlyPrice()]),
            __('cloud::docs.facts.a_year', ['price' => '$'.$pro->yearlyPrice(), 'per_month' => '$'.$pro->yearlyPricePerMonth()]),
            Number::format($pro->credits()),
            $pro->connectedMailboxes(),
            __('cloud::docs.facts.standard_throughput').' |',
        ]))
        ->toContain(__('cloud::docs.facts.multiplied_throughput', ['multiplier' => Plan::Scale->throughputMultiplier()]))
        ->toContain(__('cloud::docs.facts.from_a_year', ['price' => '$'.Number::format(Plan::Enterprise->defaultYearlyPrice())]))
        ->and($facts->expand('{{ fact:credits.table }}'))
        ->toContain('| '.__('cloud::docs.facts.trial', ['plan' => $pro->marketingLabel()]).' | '.Number::format(Plan::trialCredits()).' | '.$pro->rateLimit().' |')
        ->toContain('| '.Plan::Scale->marketingLabel().' | '.Number::format(Plan::Scale->credits()).' | '.Plan::Scale->rateLimit().' |')
        ->and(Locales::within('de', fn (): string => $facts->expand('{{ fact:plans.table }}')))
        ->toContain(Number::currency($pro->monthlyPrice(), 'USD', 'de', 0));
});

it('leaves the mailbox column out when email integration is off', function (): void {
    Feature::define(EmailIntegration::class, false);
    Feature::purge(EmailIntegration::class);

    expect(app(DocFacts::class)->expand('{{ fact:plans.table }}'))
        ->not->toContain(__('cloud::docs.facts.mailboxes'))
        ->toContain(__('cloud::docs.facts.throughput'));
});

it('resolves every fact token in every content file', function (): void {
    $files = $this->contentFiles;
    $facts = app(DocFacts::class);

    $unknown = collect($files)
        ->mapWithKeys(fn (SplFileInfo $file): array => [$file->getRelativePathname() => $facts->unknownIn($file->getContents())])
        ->filter();

    expect($files)->not->toBeEmpty()
        ->and($unknown->all())->toBe([]);
});

it('gates every page that uses a fact core does not own', function (): void {
    $files = $this->contentFiles;
    $core = new DocFacts;
    CoreFacts::register($core);

    $declaresFeature = function (string $path): bool {
        if (! File::exists($path)) {
            return false;
        }

        $yaml = explode("\n---\n", substr(File::get($path), 4), 2)[0];

        return isset(Yaml::parse($yaml)['feature']);
    };

    $ungated = collect($files)
        ->filter(fn (SplFileInfo $file): bool => $core->unknownIn($file->getContents()) !== [])
        ->reject(fn (SplFileInfo $file): bool => $declaresFeature($file->getPathname())
            || $declaresFeature($file->getPath().'/_index.md'))
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
        ->values();

    expect($files)->not->toBeEmpty()
        ->and($ungated->all())->toBe([]);
});
