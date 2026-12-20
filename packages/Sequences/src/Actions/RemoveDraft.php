<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Relaticle\EmailIntegration\Actions\DeleteEmailDraftAction;
use Relaticle\EmailIntegration\Enums\EmailStatus;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Models\Scopes\ActiveAccountScope;
use Relaticle\Sequences\Models\SequenceMessage;

final readonly class RemoveDraft
{
    public function __construct(private DeleteEmailDraftAction $delete) {}

    // The link goes first: a draft that is still linked can only be removed from here.
    public function execute(SequenceMessage $message): void
    {
        if ($message->draft_id === null) {
            return;
        }
        $draft = Email::query()->withoutGlobalScope(ActiveAccountScope::class)->where('status', EmailStatus::DRAFT)->find($message->draft_id);
        $message->update(['draft_id' => null]);
        $author = $draft?->user()->first();
        if ($draft instanceof Email && $author instanceof User) {
            $this->delete->executeIfExists($author->forceFill(['current_workspace_id' => $draft->workspace_id]), $draft->id);
        }
    }
}
