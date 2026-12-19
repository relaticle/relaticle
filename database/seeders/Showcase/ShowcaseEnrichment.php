<?php

declare(strict_types=1);

namespace Database\Seeders\Showcase;

use App\Actions\People\UpdatePeople;
use App\Contracts\Entitlements;
use App\Enums\CreationSource;
use App\Enums\MediaCollection;
use App\Models\Company;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CurrentSource;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Relaticle\Enrichment\Actions\CreateEnrichedAttributes;
use Relaticle\Enrichment\Actions\FillMappedAttributes;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Models\Enrichment;

// Leaves what the enrichment sweep leaves in an HQ workspace, with the stored profiles in place of the Treg lookups.
final class ShowcaseEnrichment
{
    /** @var array<string, array{headline: string, city: string, region: string, country: string, photo: bool}> */
    private const array PEOPLE = [
        'maya' => ['headline' => 'Revenue operations at Stripe', 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'photo' => true],
        'daniel' => ['headline' => 'Billing engineering at Stripe. Invoicing, payments and revenue recognition.', 'city' => 'Dublin', 'region' => 'County Dublin', 'country' => 'Ireland', 'photo' => true],
        'lucas' => ['headline' => 'VP of Sales at Linear', 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'photo' => true],
        'leo' => ['headline' => 'Partnerships at Notion', 'city' => 'New York', 'region' => 'New York', 'country' => 'United States', 'photo' => true],
        'hannah' => ['headline' => 'Design operations at Figma', 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'photo' => true],
        'amara' => ['headline' => 'Building tools for hosts at Airbnb', 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'photo' => true],
        'elena' => ['headline' => 'Partnerships at Vercel', 'city' => 'Milan', 'region' => 'Lombardy', 'country' => 'Italy', 'photo' => true],
        'priya' => ['headline' => 'Growth at Datadog', 'city' => 'New York', 'region' => 'New York', 'country' => 'United States', 'photo' => true],
        'jordan' => ['headline' => 'Enterprise sales at Shopify', 'city' => 'Ottawa', 'region' => 'Ontario', 'country' => 'Canada', 'photo' => true],
        'kenji' => ['headline' => 'Enterprise accounts at Atlassian', 'city' => 'Sydney', 'region' => 'New South Wales', 'country' => 'Australia', 'photo' => true],
        'ingrid' => ['headline' => 'Business development at Spotify', 'city' => 'Stockholm', 'region' => 'Stockholm County', 'country' => 'Sweden', 'photo' => true],
        'rachel' => ['headline' => 'Revenue leader at Zoom', 'city' => 'San Jose', 'region' => 'California', 'country' => 'United States', 'photo' => true],
        'noah' => ['headline' => 'Sales operations at Canva', 'city' => 'Sydney', 'region' => 'New South Wales', 'country' => 'Australia', 'photo' => false],
        'omar' => ['headline' => 'Customer success at Intercom', 'city' => 'Dublin', 'region' => 'County Dublin', 'country' => 'Ireland', 'photo' => false],
        'ben' => ['headline' => 'Platform partnerships at Slack', 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'photo' => false],
    ];

    /** @var array<string, array{description: string, industry: string, employee_range: string, founded_year: int, city: string, region: string, country: string, revenue_range: string}> */
    private const array COMPANIES = [
        'stripe' => ['description' => 'Financial infrastructure for the internet.', 'industry' => 'Financial Services', 'employee_range' => '5001-10000', 'founded_year' => 2010, 'city' => 'South San Francisco', 'region' => 'California', 'country' => 'United States', 'revenue_range' => '$1B+'],
        'linear' => ['description' => 'A planning and issue tracking tool for product teams.', 'industry' => 'Software Development', 'employee_range' => '51-200', 'founded_year' => 2019, 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'revenue_range' => '$10M-$50M'],
        'notion' => ['description' => 'The connected workspace for docs, wikis and projects.', 'industry' => 'Software Development', 'employee_range' => '501-1000', 'founded_year' => 2013, 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'revenue_range' => '$100M-$500M'],
        'figma' => ['description' => 'A collaborative interface design tool.', 'industry' => 'Software Development', 'employee_range' => '1001-5000', 'founded_year' => 2012, 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'revenue_range' => '$500M-$1B'],
        'airbnb' => ['description' => 'A community marketplace for stays and experiences.', 'industry' => 'Hospitality', 'employee_range' => '5001-10000', 'founded_year' => 2008, 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'revenue_range' => '$1B+'],
        'vercel' => ['description' => 'The frontend cloud for building and scaling web apps.', 'industry' => 'Software Development', 'employee_range' => '501-1000', 'founded_year' => 2015, 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'revenue_range' => '$100M-$500M'],
        'datadog' => ['description' => 'Monitoring and security for cloud applications.', 'industry' => 'Software Development', 'employee_range' => '5001-10000', 'founded_year' => 2010, 'city' => 'New York', 'region' => 'New York', 'country' => 'United States', 'revenue_range' => '$1B+'],
        'shopify' => ['description' => 'A commerce platform for businesses of every size.', 'industry' => 'Software Development', 'employee_range' => '10001+', 'founded_year' => 2006, 'city' => 'Ottawa', 'region' => 'Ontario', 'country' => 'Canada', 'revenue_range' => '$1B+'],
        'atlassian' => ['description' => 'Collaboration software for software, IT and business teams.', 'industry' => 'Software Development', 'employee_range' => '10001+', 'founded_year' => 2002, 'city' => 'Sydney', 'region' => 'New South Wales', 'country' => 'Australia', 'revenue_range' => '$1B+'],
        'spotify' => ['description' => 'Audio streaming for music and podcasts.', 'industry' => 'Entertainment Providers', 'employee_range' => '5001-10000', 'founded_year' => 2006, 'city' => 'Stockholm', 'region' => 'Stockholm County', 'country' => 'Sweden', 'revenue_range' => '$1B+'],
        'supabase' => ['description' => 'The open source Postgres development platform.', 'industry' => 'Software Development', 'employee_range' => '51-200', 'founded_year' => 2020, 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'revenue_range' => '$10M-$50M'],
        'slack' => ['description' => 'A messaging platform that brings teams and tools together.', 'industry' => 'Software Development', 'employee_range' => '1001-5000', 'founded_year' => 2009, 'city' => 'San Francisco', 'region' => 'California', 'country' => 'United States', 'revenue_range' => '$1B+'],
    ];

    private const array NO_MATCH = ['grace', 'tomas'];

    /**
     * @param  array<string, array<string, Model>>  $records
     */
    public function seed(Workspace $workspace, User $owner, array $records): string
    {
        $allowed = false;
        $this->withGateOpen(static function () use ($workspace, &$allowed): void {
            $allowed = resolve(Entitlements::class)->enrichmentAllowance($workspace) > 0;
            if ($allowed) {
                resolve(CreateEnrichedAttributes::class)->execute($workspace);
            }
        });
        if (! $allowed) {
            return 'Enable enrichment for workspace '.$workspace->getKey().' and seed again to add enrichment';
        }

        foreach (self::COMPANIES as $key => $profile) {
            $this->matched($owner, $records['company'][$key], EnrichmentKind::CompaniesProfile, $profile);
        }

        foreach (self::PEOPLE as $key => $profile) {
            $person = $records['people'][$key];
            $row = $this->matched($owner, $person, EnrichmentKind::PeopleLinkedIn, $profile);
            if ($profile['photo'] && $person instanceof People) {
                $this->photo($row, $person, $key);
            }
        }

        foreach (self::NO_MATCH as $key) {
            $this->row($owner, $records['people'][$key], EnrichmentKind::PeopleLinkedIn, EnrichmentStatus::NoMatch);
        }

        $maya = $records['people']['maya']->fresh();
        if ($maya instanceof People) {
            Auth::setUser($owner);
            CurrentSource::during(CreationSource::WEB, static fn (): People => resolve(UpdatePeople::class)
                ->execute($owner, $maya, ['custom_attributes' => ['location' => 'Seattle, Washington, United States']]));
            Auth::forgetUser();
        }

        return '';
    }

    // The gate opens only in production and testing, so a dev site never reaches Treg. This seed reaches no provider either.
    private function withGateOpen(Closure $create): void
    {
        $environment = app()->environment();
        $config = config('enrichment');
        app()->instance('env', 'testing');
        config(['enrichment.live' => true, 'enrichment.treg.token' => 'showcase', 'enrichment.treg.org' => 1, 'enrichment.treg.daily_micro' => 1]);

        try {
            $create();
        } finally {
            app()->instance('env', $environment);
            config(['enrichment' => $config]);
        }
    }

    /**
     * @param  array<string, string|int|bool>  $profile
     */
    private function matched(User $owner, Model $record, EnrichmentKind $kind, array $profile): Enrichment
    {
        $row = $this->row($owner, $record, $kind, EnrichmentStatus::Applied, EnrichmentField::stored($kind, $profile));
        resolve(FillMappedAttributes::class)->execute($row, $record);

        return $row;
    }

    /**
     * @param  array<string, mixed>|null  $profile
     */
    private function row(User $owner, Model $record, EnrichmentKind $kind, EnrichmentStatus $status, ?array $profile = null): Enrichment
    {
        return Enrichment::query()->create([
            'workspace_id' => $record->getAttribute('workspace_id'),
            'record_type' => $record->getMorphClass(),
            'record_id' => $record->getKey(),
            'kind' => $kind,
            'status' => $status,
            'source' => CreationSource::SYSTEM,
            'requested_by' => $owner->getKey(),
            'profile' => $profile,
            'lookups' => $record instanceof Company ? 1 : 2,
            'cost_micro' => $record instanceof Company ? 2000 : 4855,
            'looked_up_at' => now(),
        ]);
    }

    // The state StoreEnrichedPhoto leaves once the download lands.
    private function photo(Enrichment $row, People $person, string $key): void
    {
        $media = $person->addMedia(__DIR__."/assets/people/{$key}.jpg")
            ->preservingOriginal()
            ->usingFileName(MediaCollection::Avatar->value.'.jpg')
            ->withAttributes(['workspace_id' => $person->workspace_id])
            ->toMediaCollection(MediaCollection::Avatar->value);

        $row->update(['written' => [...$row->writtenEntries(), [
            'target' => 'photo', 'before' => null, 'after' => $media->uuid, 'rule' => 'full_name',
            'at' => now()->toIso8601ZuluString(), 'candidate' => (string) Str::uuid(),
        ]]]);
    }
}
