<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\EmailAttachment;

final readonly class DeleteStoredEmailBatch
{
    private const int EMAILS_PER_BATCH = 1000;

    public function execute(User|Workspace $owner): int
    {
        // Oldest first: an owner who cancels the deletion partway keeps the recent mail.
        $emailIds = Email::query()
            ->withoutGlobalScopes()
            ->ownedBy($owner)
            ->oldest('sent_at')
            ->limit(self::EMAILS_PER_BATCH)
            ->pluck('id');

        if ($emailIds->isEmpty()) {
            return 0;
        }

        $paths = EmailAttachment::query()
            ->whereNotNull('storage_path')
            ->whereIn('email_id', $emailIds)
            ->pluck('storage_path')
            ->all();

        Email::query()->withoutGlobalScopes()->whereKey($emailIds)->forceDelete();

        DB::afterCommit(static fn (): bool => Storage::disk(EmailAttachment::disk())->delete($paths));

        return $emailIds->count();
    }
}
