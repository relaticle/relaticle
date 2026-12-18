<?php

declare(strict_types=1);

use App\Enums\Plan;
use App\Features\Billing;
use App\Features\EmailIntegration;
use App\Support\Locales;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Billing\Queries\InactiveTrialWorkspacesQuery;
use Relaticle\Cloud\Docs\Facts\CloudFacts;
use Relaticle\Documentation\Facts\CoreFacts;
use Relaticle\Documentation\Facts\DocFacts;
use Symfony\Component\Finder\SplFileInfo;
use Symfony\Component\Yaml\Yaml;

mutates(CloudFacts::class);

/** @return list<SplFileInfo> */
function cloudDocFactsContentFiles(string $root): array
{
    return collect(File::allFiles($root))
        ->filter(fn (SplFileInfo $file): bool => $file->getExtension() === 'md')
        ->values()
        ->all();
}

function cloudDocFactsGatedOnBilling(SplFileInfo $file): bool
{
    $gatesOnBilling = function (string $path): bool {
        if (! File::exists($path)) {
            return false;
        }

        $yaml = explode("\n---\n", substr(File::get($path), 4), 2)[0];

        return (Yaml::parse($yaml)['feature'] ?? null) === class_basename(Billing::class);
    };

    return $gatesOnBilling($file->getPathname()) || $gatesOnBilling($file->getPath().'/_index.md');
}

/**
 * @param  iterable<SplFileInfo>  $files
 * @return array<string, list<string>>
 */
function cloudDocFactsUnknownTokens(iterable $files): array
{
    app()->forgetInstance(DocFacts::class);
    $facts = app(DocFacts::class);

    return collect($files)
        ->mapWithKeys(fn (SplFileInfo $file): array => [$file->getRelativePathname() => $facts->unknownIn($file->getContents())])
        ->filter()
        ->all();
}

/** @return list<string> */
function cloudDocFactsPagesOutsideBilling(string $root): array
{
    $core = new DocFacts;
    CoreFacts::register($core);

    return collect(cloudDocFactsContentFiles($root))
        ->filter(fn (SplFileInfo $file): bool => $core->unknownIn($file->getContents()) !== [])
        ->reject(fn (SplFileInfo $file): bool => cloudDocFactsGatedOnBilling($file))
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
        ->values()
        ->all();
}

function writeCloudFactsFixture(string $root, string $feature): void
{
    File::ensureDirectoryExists("{$root}/help/open");
    File::put("{$root}/help/open/_index.md", "---\ntitle: Open\ndescription: An open category.\norder: 1\n---\n\nCategory.\n");
    File::put("{$root}/help/open/page.md", "---\ntitle: Page\ndescription: A page.\norder: 1\nfeature: {$feature}\n---\n\n{{ fact:plans.table }}\n");
}

it('replaces the core API limits with a per-plan table', function (): void {
    $limits = app(DocFacts::class)->expand('{{ fact:api.limits }}');

    expect($limits)
        ->toContain('| '.Plan::Pro->marketingLabel().' | 600 | 300 | 60 |')
        ->toContain('| '.Plan::Scale->marketingLabel().' | '.Number::format(Plan::Scale->apiLimits()['workspace']).' |')
        ->toContain('| '.Plan::Enterprise->marketingLabel().' | '.__('cloud::billing.allowance.agreed').' |')
        ->not->toContain(__('Requests per workspace'))
        ->not->toContain(Plan::Baseline->marketingLabel());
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
        ->toContain('$'.Number::format(Plan::Enterprise->defaultYearlyPrice(), locale: 'de'))
        ->toContain(__('cloud::docs.facts.a_month', ['price' => '$'.$pro->monthlyPrice()], 'de'));
});

it('reads the trial mailbox limit and how long a paused trial is kept from their owners', function (): void {
    $facts = app(DocFacts::class);

    expect($facts->expand('{{ fact:trial.mailboxes }}'))->toBe((string) Plan::trialConnectedMailboxes())
        ->and($facts->expand('{{ fact:trial.keep_days }}'))->toBe((string) InactiveTrialWorkspacesQuery::KEEP_DAYS);
});

it('leaves the mailbox column out when email integration is off', function (): void {
    Feature::define(EmailIntegration::class, false);
    Feature::purge(EmailIntegration::class);

    expect(app(DocFacts::class)->expand('{{ fact:plans.table }}'))
        ->not->toContain(__('cloud::docs.facts.mailboxes'))
        ->toContain(__('cloud::docs.facts.throughput'));
});

it('resolves every fact token in every content file', function (): void {
    [$billingPages, $otherPages] = collect(cloudDocFactsContentFiles(config('documentation.content_path')))
        ->partition(fn (SplFileInfo $file): bool => cloudDocFactsGatedOnBilling($file));

    $unknownWithoutBilling = cloudDocFactsUnknownTokens($otherPages);
    withHostedBilling();

    expect($billingPages)->not->toBeEmpty()
        ->and($otherPages)->not->toBeEmpty()
        ->and($unknownWithoutBilling)->toBe([])
        ->and(cloudDocFactsUnknownTokens($billingPages))->toBe([]);
});

it('gates every page that uses a fact core does not own on billing', function (): void {
    expect(cloudDocFactsContentFiles(config('documentation.content_path')))->not->toBeEmpty()
        ->and(cloudDocFactsPagesOutsideBilling(config('documentation.content_path')))->toBe([]);
});

it('flags a page with a cloud fact gated on a flag other than billing', function (): void {
    $root = storage_path('framework/testing/cloud-doc-facts-'.Str::random(8));

    try {
        writeCloudFactsFixture($root, class_basename(EmailIntegration::class));
        $outsideBilling = cloudDocFactsPagesOutsideBilling($root);

        writeCloudFactsFixture($root, class_basename(Billing::class));

        expect($outsideBilling)->toBe(['help/open/page.md'])
            ->and(cloudDocFactsPagesOutsideBilling($root))->toBe([]);
    } finally {
        File::deleteDirectory($root);
    }
});
