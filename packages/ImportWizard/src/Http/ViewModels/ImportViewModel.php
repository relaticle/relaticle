<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Http\ViewModels;

use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\IconPath;
use App\Support\Words;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Presenters\RecordTableProps;
use Illuminate\Support\Number;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\Documentation\Support\DocUrl;
use Relaticle\ImportWizard\Actions\OpenImportReview;
use Relaticle\ImportWizard\Data\ColumnData;
use Relaticle\ImportWizard\Data\PreviewSelection;
use Relaticle\ImportWizard\Data\ReviewSelection;
use Relaticle\ImportWizard\Enums\ImportEntityType;
use Relaticle\ImportWizard\Enums\ImportStatus;
use Relaticle\ImportWizard\Enums\ReviewFilter;
use Relaticle\ImportWizard\Enums\SortDirection;
use Relaticle\ImportWizard\Enums\SortField;
use Relaticle\ImportWizard\Http\Requests\ImportFileRequest;
use Relaticle\ImportWizard\Models\Import;
use Relaticle\ImportWizard\Store\ImportStore;
use Relaticle\ImportWizard\Support\ImportFileLoader;

/**
 * The wizard on the step its import is on. Without an import, or once its rows are cleaned up, it asks for a file.
 */
final readonly class ImportViewModel implements ProvidesInertiaProperties
{
    public function __construct(private RecordPage $records, private User $user, private Workspace $workspace, private ?Import $import) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $type = ImportEntityType::of($this->records->entity());

        return [
            'title' => __('Import :entity', ['entity' => $type->label()]),
            'subtitle' => __('Import :entity from a CSV file', ['entity' => $type->label()]),
            'records' => [
                'label' => __("{$this->records->entity()->words()}.navigation_label"),
                'icon' => $this->records->entity()->iconPath(),
                'url' => resolve(CanonicalRecordUrl::class)->recordsUrl($this->records->entity(), $this->workspace),
            ],
            'type' => $this->records,
            'maxBytes' => ImportFileRequest::maxBytes(),
            'guideUrl' => DocUrl::helpCategory('import'),
            ...$this->step(),
            'strings' => $this->strings(...),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function step(): array
    {
        $import = $this->import;
        $store = $import instanceof Import ? ImportStore::forRead($import->id) : null;

        if (! $import instanceof Import || ! $store instanceof ImportStore || $import->status === ImportStatus::Uploading) {
            return ['step' => 'upload', 'importId' => null];
        }

        $column = $import->columnMappings()->first();

        return ['importId' => $import->id, ...match (true) {
            $import->status === ImportStatus::Mapping, ! $column instanceof ColumnData => [
                'step' => 'mapping',
                'mapping' => fn (): array => resolve(ImportMappingViewModel::class, ['import' => $import, 'store' => $store])->toArray(),
            ],
            $import->status === ImportStatus::Reviewing => [
                'step' => 'review',
                'review' => fn (): array => $this->review($import, $store, $column),
                'reviewChoices' => $this->reviewChoices(...),
            ],
            default => [
                'step' => 'preview',
                'preview' => fn (): array => resolve(ImportPreviewViewModel::class, ['import' => $import, 'store' => $store, 'selection' => new PreviewSelection])->toArray(),
            ],
        }];
    }

    /**
     * @return array<string, mixed>
     */
    private function review(Import $import, ImportStore $store, ColumnData $column): array
    {
        return resolve(ImportReviewViewModel::class, [
            'import' => $import,
            'store' => $store,
            'state' => resolve(OpenImportReview::class)->execute($this->user, $import),
            'selection' => new ReviewSelection($column),
        ])->toArray();
    }

    /**
     * @return array<string, list<array{value: string, label: string, icon: ?string}>>
     */
    private function reviewChoices(): array
    {
        $choice = static fn (ReviewFilter|SortField|SortDirection $case): array => [
            'value' => $case->value,
            'label' => $case->getLabel(),
            'icon' => $case->getIcon() === null ? null : IconPath::for($case->getIcon()),
        ];

        return [
            'filters' => array_map($choice, ReviewFilter::cases()),
            'sorts' => array_map($choice, SortField::cases()),
            'directions' => array_map($choice, SortDirection::cases()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function strings(): array
    {
        return [
            'ui' => resolve(RecordTableProps::class)->interfaceStrings($this->records->entity()),
            'views' => ['back' => __('filament/panel.tables.views.back')],
            'heading' => __('import-wizard-new::pages.heading'),
            'actions' => Words::of('import-wizard-new::actions'),
            'steps' => [
                'label' => __('Progress'),
                'upload' => __('Upload'),
                'mapping' => __('Map'),
                'review' => __('Review'),
                'preview' => __('Import'),
            ],
            'upload' => $this->uploadStrings(),
            'mapping' => $this->mappingStrings(),
            'review' => $this->reviewStrings(),
            'preview' => $this->previewStrings(),
            'pages' => ['previous' => __('Previous'), 'next' => __('Next')],
            'back' => __('Back'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function uploadStrings(): array
    {
        return [
            'drop' => __('Drop your .CSV file onto this area to upload'),
            'limits' => __('Max :rows rows • Max 10MB', ['rows' => Number::format(resolve(ImportFileLoader::class)->maxRows())]),
            'or' => __('or'),
            'choose' => __('Choose a .CSV file'),
            'choose_label' => __('Choose CSV file to upload'),
            'analyzing' => __('Analyzing your file...'),
            'detecting' => __('Detecting columns and counting rows'),
            'columns_found' => __('Columns found'),
            'rows_found' => __('Rows found'),
            'columns' => __('Column preview'),
            'guide' => __('Import Guide'),
            'processing' => __('Processing...'),
            'too_large' => ImportFileRequest::tooLarge(),
            'failed' => __('import-wizard-new::validation.upload_failed'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mappingStrings(): array
    {
        return [
            'column' => __('File column'),
            'target' => __('Map to'),
            'preview' => __('Preview'),
            'samples' => __('Showing sample values'),
            'required' => __('Required:'),
            'select' => __('Select attribute'),
            'select_for' => __('Map column :column to an attribute'),
            'clear' => __('Clear mapping'),
            'targets' => __('Available attributes'),
            'search' => __('Search...'),
            'search_targets' => __('Search attributes'),
            'none' => __('No matching options'),
            'in_use' => __('in use'),
            'match_by' => __('Match by'),
            'match_options' => __('Match options for :label'),
            'creates' => __('creates'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function previewStrings(): array
    {
        return [
            ...Words::of('import-wizard-new::preview'),
            'continue_with_assistant' => __('import-wizard-new::preview.continue_with_assistant', ['name' => config('chat.assistant_name')]),
            'complete' => __('Import Complete'),
            'importing' => __('Importing...'),
            'created' => __('created'),
            'updated' => __('updated'),
            'failed_rows' => __('failed'),
            'will_create' => __('will be created'),
            'will_update' => __('will be updated'),
            'will_link' => __('will be linked'),
            'empty' => __('No rows to display'),
            'empty_links' => __('No relationships to display'),
            'value' => __('Value'),
            'resolution' => __('Resolution'),
            'rows' => __('Rows'),
            'link' => __('Link existing'),
            'create' => __('Create new'),
            'start' => __('Start Import'),
            'matching' => __('Resolving matches...'),
            'matching_failed' => __('Match resolution failed'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function reviewStrings(): array
    {
        return [
            'columns' => __('Mapped Columns'),
            'mapped_to' => __('Mapped to'),
            'retry' => __('Retry validation'),
            'checking' => __('Processing column values...'),
            'checking_description' => __('Validating and preparing data for review'),
            'complete' => __('complete'),
            'search' => __('Search...'),
            'search_options' => __('Search options'),
            'raw' => __('Raw Data'),
            'mapped' => __('Mapped Value'),
            'blank' => __('(blank)'),
            'skipped' => __('Skipped'),
            'restore' => __('Restore original value'),
            'undo' => __('Undo correction'),
            'skip' => __('Skip this value'),
            'fix' => __('Fix this value'),
            'select' => __('Select...'),
            'select_to_fix' => __('Select to fix...'),
            'no_options' => __('No matching options'),
            'manage' => __('Manage values'),
            'add' => __('Add'),
            'add_value' => __('Add value'),
            'add_new' => __('Add new value'),
            'add_text' => __('Add value...'),
            'add_email' => __('Add email...'),
            'add_tel' => __('Add phone...'),
            'add_url' => __('Add URL...'),
            'delete' => __('Delete :value'),
            'none_for_search_and_filter' => __('No values match your search and filter'),
            'none_for_search' => __('No values match ":search"'),
            'none_for_filter' => __('No :filter values'),
            'none' => __('No values to display'),
            'clear_filters' => __('Clear filters'),
        ];
    }
}
