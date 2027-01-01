<?php

declare(strict_types=1);

namespace App\Web\Records\Presenters;

use App\Models\Company;
use App\Models\Note;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use App\Web\Records\Enums\RecordPage;
use App\Web\Records\Enums\RecordTab;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

final readonly class RecordTabs
{
    public function __construct(private EmailVisibilityService $visibility) {}

    /**
     * The tabs this member may open, each under its place in the full list.
     *
     * @return array<int, RecordTab>
     */
    public function open(RecordPage $records, User $user): array
    {
        return array_filter($records->tabs(), static fn (RecordTab $tab): bool => match ($tab) {
            RecordTab::Activity => true,
            RecordTab::People => $user->can('viewAny', People::class),
            RecordTab::Tasks => $user->can('viewAny', Task::class),
            RecordTab::Notes => $user->can('viewAny', Note::class),
            RecordTab::Emails => $user->can('viewAny', Email::class),
            RecordTab::Meetings => $user->can('viewAny', Meeting::class),
        });
    }

    public function badge(User $user, Company|People|Opportunity $record, RecordTab $tab): ?string
    {
        return once(fn (): ?string => match ($tab) {
            RecordTab::People => $record instanceof Company ? $this->counted($record->people()->count()) : null,
            RecordTab::Tasks => $this->counted($record->tasks()->count()),
            RecordTab::Notes => $this->counted($record->notes()->count()),
            RecordTab::Emails => $this->visibility->visibleEmailCountBadge($record, $user),
            RecordTab::Activity, RecordTab::Meetings => null,
        });
    }

    private function counted(int $count): ?string
    {
        return $count > 0 ? (string) $count : null;
    }
}
