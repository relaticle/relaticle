<?php

declare(strict_types=1);

namespace Relaticle\Enrichment;

use App\Enums\CreationSource;
use App\Events\WorkspaceCreated;
use App\Models\Company;
use App\Models\CustomAttribute;
use App\Models\People;
use App\Models\Scopes\WorkspaceScope;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Relaticle\CustomAttributes\CustomAttributes;
use Relaticle\CustomAttributes\Enums\WriteSource;
use Relaticle\Enrichment\Actions\CreateEnrichedAttributes;
use Relaticle\Enrichment\Actions\EnrichImportedRecords;
use Relaticle\Enrichment\Actions\StoreEnrichedImage;
use Relaticle\Enrichment\Console\Commands\CreateEnrichedAttributesCommand;
use Relaticle\Enrichment\Console\Commands\PruneEnrichmentsCommand;
use Relaticle\Enrichment\Console\Commands\RefreshEnrichmentsCommand;
use Relaticle\Enrichment\Console\Commands\RunQueuedEnrichmentsCommand;
use Relaticle\Enrichment\Console\Commands\SweepEnrichmentsCommand;
use Relaticle\Enrichment\Data\AutofillSetting;
use Relaticle\Enrichment\Enums\EnrichedAttribute;
use Relaticle\Enrichment\Enums\EnrichmentKind;
use Relaticle\Enrichment\Enums\EnrichmentStatus;
use Relaticle\Enrichment\Enums\TregEndpoint;
use Relaticle\Enrichment\Filament\AutofillActions;
use Relaticle\Enrichment\Filament\AutofillFormSection;
use Relaticle\Enrichment\Jobs\EnrichNewRecord;
use Relaticle\Enrichment\Kinds\AttributesAutofill;
use Relaticle\Enrichment\Models\Enrichment;
use Relaticle\ImportWizard\Events\CustomAttributeValuesImported;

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

        // The record's own workspace filters the delete, so a purge job or command with no workspace bound still reaches its rows.
        foreach ([People::class, Company::class] as $model) {
            $model::forceDeleted(static function (People|Company $record): void {
                $rows = Enrichment::query()->forRecord($record)->get(['id', 'workspace_id', 'kind', 'status', 'attempt']);
                foreach ($rows as $row) {
                    EnrichmentUsage::release($row->id);
                }

                resolve(AttributesAutofill::class)->releaseWaiting($rows);
                Enrichment::query()->forRecord($record)->delete();
            });
            // Sample addresses are invented, and an import writes addresses after the record, so its event asks instead.
            $model::created(static function (People|Company $record): void {
                if (! in_array($record->creation_source, [CreationSource::SAMPLE, CreationSource::IMPORT], true)
                    && EnrichmentGate::allowance($record->workspace_id) > 0) {
                    $record->flushPendingCustomAttributes();
                    dispatch(new EnrichNewRecord(EnrichmentKind::lookingUp($record), [$record->getKey()], $record->workspace_id))->afterCommit();
                }
            });
        }

        // The database cascade removes the attribute's rows, so a job lost from the queue leaves no row to release.
        CustomAttribute::deleting(static function (CustomAttribute $attribute): void {
            resolve(AttributesAutofill::class)->releaseWaiting(Enrichment::query()->withoutGlobalScope(WorkspaceScope::class)
                ->where('workspace_id', $attribute->tenant_id)->where('custom_attribute_id', $attribute->getKey())
                ->where('status', EnrichmentStatus::Queued)->get(['id', 'workspace_id', 'kind', 'status', 'attempt']));
        });

        Event::listen(static function (CustomAttributeValuesImported $event): void {
            resolve(EnrichImportedRecords::class)->execute($event);
        });

        $this->registerAttributeHooks();
        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_END,
            static fn (): string => Filament::getCurrentPanel()?->getId() === 'app'
                ? Blade::render("@vite(['packages/Enrichment/resources/js/prompt-editor.js'])")
                : '',
        );
        Event::listen(static function (WorkspaceCreated $event): void {
            resolve(CreateEnrichedAttributes::class)->execute($event->workspace);
        });

        if ($this->app->runningInConsole()) {
            $this->commands([RunQueuedEnrichmentsCommand::class, PruneEnrichmentsCommand::class, CreateEnrichedAttributesCommand::class, SweepEnrichmentsCommand::class, RefreshEnrichmentsCommand::class]);
        }
    }

    private function registerAttributeHooks(): void
    {
        CustomAttributes::registerFieldFormSection(AutofillFormSection::components(...));
        // The set stays enriched without an allowance, because its lock does too.
        $enriched = static fn (CustomAttribute $attribute): bool => EnrichedAttribute::inSet($attribute)
            || (EnrichedAttribute::written($attribute) && ($attribute->isSystemDefined() || EnrichmentGate::allowance((string) $attribute->tenant_id) > 0));
        CustomAttributes::lockWhen(static fn (CustomAttribute $attribute): bool => $attribute->isSystemDefined() && EnrichedAttribute::marks($attribute));
        CustomAttributes::hasSourceWhen(WriteSource::Enrichment, $enriched, static fn (): string => (string) __('enrichment::enrichment.marker.enriched'));
        CustomAttributes::hasSourceWhen(
            WriteSource::Ai,
            static fn (CustomAttribute $attribute): bool => AutofillSetting::of($attribute)->on(),
            static fn (): string => (string) __('enrichment::enrichment.marker.ai_autofill'),
        );
        CustomAttributes::showConfidenceWhen(static fn (CustomAttribute $attribute): bool => AutofillSetting::of($attribute)->showsConfidence());
        CustomAttributes::registerValueAction(AutofillActions::valueAction());
        CustomAttributes::registerBadge(static function (CustomAttribute $attribute) use ($enriched): ?string {
            $badge = __('enrichment::enrichment.badge');

            return $enriched($attribute) && is_string($badge) ? $badge : null;
        });
    }

    private function active(): bool
    {
        return $this->app->runningUnitTests() || EnrichmentGate::configured();
    }
}
