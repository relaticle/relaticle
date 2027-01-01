<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\ViewModels;

use App\Models\User;
use App\Models\Workspace;
use App\Support\IconPath;
use App\Support\Words;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Relaticle\EmailIntegration\Enums\ContactCreationMode;
use Relaticle\EmailIntegration\Enums\EmailBlocklistType;
use Relaticle\EmailIntegration\Enums\EmailVisibilityEnforcement;
use Relaticle\EmailIntegration\Http\Presenters\EmailSettingsFrame;
use Relaticle\EmailIntegration\Models\WorkspaceEmailBlocklist;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

final readonly class EmailPrivacyViewModel implements ProvidesInertiaProperties
{
    /**
     * @param  'visibility'|'record_creation'  $tab
     */
    public function __construct(
        private User $user,
        private Workspace $workspace,
        private string $tab,
        private EmailSettingsFrame $frame,
        private EmailVisibilityService $visibility,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            ...$this->frame->of($context->request),
            'sections' => fn (): array => $this->frame->sections($this->user, $this->workspace, $this->tab),
            'title' => __("filament/pages/email-privacy-settings.tabs.{$this->tab}"),
            ...$this->tab === 'visibility' ? $this->visibilityProps() : $this->creationProps(),
            'strings' => fn (): array => [
                'privacy' => Words::of('filament/pages/email-privacy-settings'),
                'sections' => __('filament/pages/email-privacy-settings.tabs.aria'),
                'no_results' => __('filament/pages/email-inbox.list_empty.no_results'),
                ...$this->frame->words(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function visibilityProps(): array
    {
        return [
            'visibility' => $this->entries(...),
            'enforcements' => fn (): array => array_map(static fn (EmailVisibilityEnforcement $level): array => [
                'value' => $level,
                'label' => $level->getLabel(),
                'description' => $level->getDescription(),
            ], EmailVisibilityEnforcement::cases()),
        ];
    }

    /**
     * The rows no one can change stand first: they protect the members of the workspace themselves.
     *
     * @return array{rows: list<array<string, mixed>>, hasOwn: bool}
     */
    private function entries(): array
    {
        $own = WorkspaceEmailBlocklist::query()->where('workspace_id', $this->workspace->getKey())->with('creator')->latest()->orderBy('id')->get();

        return [
            'hasOwn' => $own->isNotEmpty(),
            'rows' => array_values(array_map(static fn (array $row): array => [
                'key' => $row['key'],
                'id' => $row['entry_id'] ?? null,
                'address' => $row['address'],
                'includesSubdomains' => ($row['type'] ?? null) === EmailBlocklistType::DOMAIN->value ? $row['include_subdomains'] ?? false : null,
                'enforcement' => $row['enforcement_value'],
                'updated' => $row['updated_at'] ?? null,
                'addedBy' => $row['source'],
            ], $this->visibility->visibilityTableRows($this->workspace, $own))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function creationProps(): array
    {
        return [
            'creation' => fn (): array => [
                'mode' => $this->workspace->contact_creation_mode ?? ContactCreationMode::Selective,
                'createsCompanies' => $this->workspace->auto_create_companies,
            ],
            'modes' => fn (): array => array_map(static fn (ContactCreationMode $mode): array => [
                'value' => $mode,
                'label' => $mode->getLabel(),
                'description' => $mode->getDescription(),
                'icon' => IconPath::for($mode->getIcon()),
                'badge' => $mode->isRecommended() ? __('filament/pages/email-privacy-settings.record_creation.recommended') : null,
            ], ContactCreationMode::cases()),
            'companyIcon' => IconPath::for('lucide-building-complex'),
        ];
    }
}
