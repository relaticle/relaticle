<?php

declare(strict_types=1);

use App\Enums\CustomAttributes\CompanyField;
use App\Models\Company;

it('shows the company icon when the brand logo fails to load', function (): void {
    config()->set('services.brandfetch.client_id', 'test-client');

    $owner = companiesOwner();
    Company::factory()->recycle([$owner, $owner->currentWorkspace])->create([
        'name' => 'Acme Corp',
        'custom_attributes' => [CompanyField::DOMAINS->value => ['acme-logo-fallback.invalid']],
    ]);

    $name = companyListRow('Acme Corp', 'td[data-column="name"]');

    openCompaniesList($owner)
        ->assertVisible("{$name} >> [data-record-icon]")
        ->assertMissing("{$name} >> img")
        ->assertScript("performance.getEntriesByType('resource').some(({ name }) => name.startsWith('https://cdn.brandfetch.io/domain/acme-logo-fallback.invalid/'))", true);
});
