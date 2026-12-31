<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;

final readonly class ComposedEmailsQuery
{
    public function draft(User $user, string $id): ?Email
    {
        return Email::query()
            ->composedBy($user)
            ->where('status', EmailStatus::DRAFT)
            ->whereKey($id)
            ->first();
    }

    public function outbox(User $user, string $id): ?Email
    {
        return Email::query()
            ->composedBy($user)
            ->whereNot('status', EmailStatus::DRAFT)
            ->whereKey($id)
            ->first();
    }

    /**
     * @param  array<int, string>  $ids
     * @return Collection<int, Email>
     */
    public function outboxMany(User $user, array $ids): Collection
    {
        return Email::query()
            ->composedBy($user)
            ->whereNot('status', EmailStatus::DRAFT)
            ->whereKey($ids)
            ->get();
    }
}
