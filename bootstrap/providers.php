<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AppPanelProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HealthServiceProvider;
use App\Providers\HorizonServiceProvider;
use App\Providers\JetstreamServiceProvider;
use App\Providers\LocaleServiceProvider;
use App\Providers\MacroServiceProvider;
use Relaticle\Chat\ChatServiceProvider;
use Relaticle\Cloud\CloudServiceProvider;
use Relaticle\CustomAttributes\CustomAttributesServiceProvider;
use Relaticle\Documentation\DocumentationServiceProvider;
use Relaticle\EmailIntegration\EmailIntegrationServiceProvider;
use Relaticle\Enrichment\EnrichmentServiceProvider;
use Relaticle\ImportWizard\ImportWizardNewServiceProvider;
use Relaticle\Sequences\SequencesServiceProvider;
use Relaticle\SystemAdmin\SystemAdminPanelProvider;

return [
    AppServiceProvider::class,
    AppPanelProvider::class,
    FortifyServiceProvider::class,
    HealthServiceProvider::class,
    HorizonServiceProvider::class,
    JetstreamServiceProvider::class,
    LocaleServiceProvider::class,
    MacroServiceProvider::class,
    CustomAttributesServiceProvider::class,
    ChatServiceProvider::class,
    DocumentationServiceProvider::class,
    EmailIntegrationServiceProvider::class,
    EnrichmentServiceProvider::class,
    ImportWizardNewServiceProvider::class,
    SequencesServiceProvider::class,
    SystemAdminPanelProvider::class,
    ...(class_exists(CloudServiceProvider::class) && config()->boolean('relaticle.cloud', false) ? [CloudServiceProvider::class] : []),
];
