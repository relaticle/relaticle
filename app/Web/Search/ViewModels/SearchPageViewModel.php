<?php

declare(strict_types=1);

namespace App\Web\Search\ViewModels;

use App\Enums\PhoneTab;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Words;
use App\Web\Search\Presenters\RecordRows;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

final readonly class SearchPageViewModel implements ProvidesInertiaProperties
{
    public const int LONGEST_QUERY = 1000;

    public function __construct(
        private User $user,
        private Workspace $workspace,
        private string $query,
        private RecordRows $rows,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'query' => $this->query,
            'groups' => fn (): array => $this->query === '' ? [] : $this->rows->found($this->user, $this->workspace, $this->query),
            'lastOpened' => fn (): array => $this->rows->lastOpened($this->user, $this->workspace),
            'chatUrl' => PhoneTab::Rela->url(),
            'strings' => ['phone' => Words::of('filament/panel.phone'), 'assistant' => config()->string('chat.assistant_name')],
        ];
    }
}
