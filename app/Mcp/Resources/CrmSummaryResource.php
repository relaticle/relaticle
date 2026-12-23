<?php

declare(strict_types=1);

namespace App\Mcp\Resources;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Queries\Crm\CrmSummaryQuery;
use Laravel\Mcp\Enums\Role;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Annotations\Audience;
use Laravel\Mcp\Server\Annotations\Priority;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\MimeType;
use Laravel\Mcp\Server\Attributes\Uri;
use Laravel\Mcp\Server\Resource;

#[Description('CRM summary with record counts, pipeline by stage, open, won and lost value, and task status. Counts open opportunities without a direct open task and those without any direct task or note. The open values and total_won_value are null when no stage is marked won. total_lost_value is null when no stage is marked lost, and lost deals then count as open.')]
#[Uri('relaticle://summary/crm')]
#[MimeType('application/json')]
#[Audience([Role::User, Role::Assistant])]
#[Priority(0.5)]
final class CrmSummaryResource extends Resource
{
    public function __construct(
        private readonly CrmSummaryQuery $summary,
    ) {}

    public function shouldRegister(): bool
    {
        $token = auth()->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken || ! $token->getKey()) {
            return true;
        }

        return $token->can('read');
    }

    public function handle(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Response::text(json_encode($this->summary->get($user), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }
}
