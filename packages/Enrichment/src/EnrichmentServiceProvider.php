<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Data\CustomAttributeSettingsData;
use Relaticle\Enrichment\Actions\StoreEnrichedImage;
use Relaticle\Enrichment\Console\Commands\PruneEnrichmentsCommand;
use Relaticle\Enrichment\Console\Commands\RunQueuedEnrichmentsCommand;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\AutofillMode;
use Relaticle\Enrichment\Enums\EnrichmentField;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Filament\AutofillFormSection;
use Relaticle\Enrichment\Jobs\FillMappedAttribute;
use Relaticle\Enrichment\Models\Enrichment;

final class EnrichmentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/enrichment.php', 'enrichment');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'enrichment');
        ProtectEnrichedEdits::register();

        if (! $this->active()) {
            return;
        }

        // A private factory keeps profile queries out of global HTTP events and tracing middleware.
        $this->app->scoped('enrichment.http', static fn (): HttpFactory => (new HttpFactory)
            ->preventStrayRequests()
            ->allowStrayRequests(app()->isProduction() && EnrichmentGate::configured()
                ? [...TregEndpoint::allowList(), 'https://'.StoreEnrichedImage::HOST.'/*']
                : []));
        $this->app->when([TregClient::class, StoreEnrichedImage::class])->needs(HttpFactory::class)->give('enrichment.http');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'enrichment');

        Gate::define('offer-enrichment', EnrichmentAccess::offered(...));
        Gate::define('use-enrichment', EnrichmentAccess::allowed(...));

        if ($this->active()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }

        // The record's own workspace filters the delete, so a purge job or command with no workspace bound still reaches its rows.
        foreach ([People::class, Company::class] as $model) {
            $model::forceDeleted(static function (People|Company $record): void {
                foreach (Enrichment::query()->forRecord($record)->pluck('id') as $id) {
                    EnrichmentUsage::release($id);
                }

                Enrichment::query()->forRecord($record)->delete();
            });
        }

        CustomAttributes::registerFieldFormSection(AutofillFormSection::components(...));
        CustomAttributes::hasSourceWhen(static fn (CustomAttribute $attribute): bool => AutofillSetting::fromAdditional($attribute->settings->additional)->mode !== AutofillMode::Off
            || in_array($attribute->code, EnrichmentKind::forEntityType($attribute->entity_type)?->attributeTargets() ?? [], true)
            && EnrichmentGate::allowance((string) $attribute->tenant_id) > 0);
        CustomAttribute::created(static function (CustomAttribute $attribute): void {
            if ($attribute->active && AutofillSetting::fromAdditional($attribute->settings->additional)->enrichedFrom() instanceof EnrichmentField) {
                dispatch(new FillMappedAttribute($attribute->getKey(), (string) $attribute->tenant_id))->afterCommit();
            }
        });
        CustomAttribute::updated(static function (CustomAttribute $attribute): void {
            $field = AutofillSetting::fromAdditional($attribute->settings->additional)->enrichedFrom();
            $before = $attribute->getOriginal('settings');
            $remapped = $field !== ($before instanceof CustomAttributeSettingsData ? AutofillSetting::fromAdditional($before->additional)->enrichedFrom() : null);
            if ($field instanceof EnrichmentField && $attribute->active && ($remapped || $attribute->wasChanged('active'))) {
                dispatch(new FillMappedAttribute($attribute->getKey(), (string) $attribute->tenant_id))->afterCommit();
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RunQueuedEnrichmentsCommand::class, PruneEnrichmentsCommand::class]);
        }
    }

    private function active(): bool
    {
        return $this->app->runningUnitTests() || EnrichmentGate::configured();
    }
}
