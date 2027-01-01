<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Models\User;
use Relaticle\EmailIntegration\Queries\ComposedEmailsQuery;
use RuntimeException;

final readonly class CancelQueuedEmails
{
    public function __construct(private ComposedEmailsQuery $emails, private CancelQueuedEmailAction $cancel) {}

    /**
     * An email that left the queue since the member saw it is skipped, and the others are still cancelled.
     *
     * @param  array<int, string>  $ids
     * @return array{cancelled: int, skipped: int}
     */
    public function execute(User $user, array $ids): array
    {
        $counts = ['cancelled' => 0, 'skipped' => 0];

        foreach ($this->emails->outboxMany($user, $ids) as $email) {
            try {
                $this->cancel->execute($email);
                $counts['cancelled']++;
            } catch (RuntimeException) {
                $counts['skipped']++;
            }
        }

        return $counts;
    }
}
