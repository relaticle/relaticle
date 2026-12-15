<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Actions;

use App\Enums\CreationSource;
use App\Models\People;
use App\Models\Workspace;
use App\Support\CurrentSource;
use App\Support\Database\AdvisoryLock;
use App\Support\EmailAddress;
use Illuminate\Support\Str;
use Relaticle\CustomAttributes\Models\CustomAttribute as BaseCustomAttribute;
use Relaticle\EmailIntegration\Support\EmailAddressHeaderParser;
use Relaticle\EmailIntegration\Support\PersonEmailMatcher;

final readonly class AutoCreatePersonAction
{
    public function __construct(
        private AdvisoryLock $advisoryLock,
        private PersonEmailMatcher $personEmailMatcher,
        private EmailAddressHeaderParser $headerParser,
    ) {}

    /**
     * Find-or-create a Person for the given email address.
     *
     * Identity is the email address, never the display name: two distinct people
     * who happen to share a name must stay distinct, and the same address reuses
     * the existing record rather than spawning a duplicate. The lock serialises
     * concurrent queue workers racing the same address so the check-then-create
     * stays atomic. New records use CreationSource::MAILBOX so they are
     * distinguishable from manually created ones.
     */
    public function execute(
        string $name,
        string $emailAddress,
        string $workspaceId,
        Workspace $workspace,
        ?string $companyId = null,
    ): People {
        $canonical = EmailAddress::canonicalize($emailAddress);
        $displayName = Str::substr($this->headerParser->humanName($name, $canonical) ?? $canonical, 0, 255);
        $emailField = $this->personEmailMatcher->emailField($workspaceId);

        return CurrentSource::during(CreationSource::MAILBOX, fn (): People => $this->advisoryLock->transactional("auto-create-person:{$workspaceId}:{$canonical}", function () use ($displayName, $canonical, $workspaceId, $workspace, $companyId, $emailField): People {
            $existing = $this->personEmailMatcher->firstMatching($canonical, $workspaceId);

            if ($existing instanceof People) {
                return $existing;
            }

            $person = People::query()->create([
                'name' => $displayName,
                'workspace_id' => $workspaceId,
                'company_id' => $companyId,
            ]);

            if ($emailField instanceof BaseCustomAttribute) {
                $person->saveCustomAttributeValue($emailField, [$canonical], $workspace);
            }

            return $person;
        }));
    }
}
