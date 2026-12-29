<?php

declare(strict_types=1);

namespace App\Services\Companies;

use App\Enums\CompanyTab;
use App\Models\Company;
use App\Models\Note;
use App\Models\People;
use App\Models\Task;
use App\Models\User;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Meeting;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

final readonly class CompanyTabs
{
    public function __construct(private EmailVisibilityService $visibility) {}

    /**
     * The tabs this member may open, each under its place in the full list.
     *
     * @return array<int, CompanyTab>
     */
    public function open(User $user): array
    {
        return array_filter(CompanyTab::cases(), static fn (CompanyTab $tab): bool => match ($tab) {
            CompanyTab::Activity => true,
            CompanyTab::People => $user->can('viewAny', People::class),
            CompanyTab::Tasks => $user->can('viewAny', Task::class),
            CompanyTab::Notes => $user->can('viewAny', Note::class),
            CompanyTab::Emails => $user->can('viewAny', Email::class),
            CompanyTab::Meetings => $user->can('viewAny', Meeting::class),
        });
    }

    public function badge(User $user, Company $company, CompanyTab $tab): ?string
    {
        return once(fn (): ?string => match ($tab) {
            CompanyTab::People => $this->counted($company->people()->count()),
            CompanyTab::Tasks => $this->counted($company->tasks()->count()),
            CompanyTab::Notes => $this->counted($company->notes()->count()),
            CompanyTab::Emails => $this->visibility->visibleEmailCountBadge($company, $user),
            CompanyTab::Activity, CompanyTab::Meetings => null,
        });
    }

    private function counted(int $count): ?string
    {
        return $count > 0 ? (string) $count : null;
    }
}
