<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Services;

use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Closure;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Data\ComposerDraft;
use Relaticle\EmailIntegration\Filament\RichContent\SignatureBlock;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Queries\PersonByEmailQuery;
use Relaticle\EmailIntegration\Support\ComposerInlineImage;
use Relaticle\EmailIntegration\Support\PersonRecipientFormatter;
use stdClass;
use Tiptap\Editor;

final readonly class ComposerContent
{
    public function __construct(private EmailTemplateRenderService $renderer, private PersonByEmailQuery $personByEmail, private ComposerInlineImage $images) {}

    /**
     * An editor nobody wrote in still holds `<p></p>`. A body with only a signature or an image is a real email.
     */
    public function isBlank(string $bodyHtml): bool
    {
        return trim(strip_tags($bodyHtml)) === ''
            && ! str_contains($bodyHtml, 'data-id="'.SignatureBlock::ID.'"')
            && ! str_contains($bodyHtml, '<img');
    }

    /**
     * Holds only what the composer filled in by itself, so there is no work to save.
     */
    public function isUntouched(ComposerDraft $draft, bool $hasUploads): bool
    {
        return (blank($draft->subject) || $draft->subject === $draft->prefilledSubject)
            && $this->isBlank($this->renderer->stripSignatureBlock($draft->bodyHtml))
            && array_diff($draft->to, $draft->prefilledTo) === []
            && $draft->cc === []
            && $draft->bcc === []
            && $draft->massRecipients === []
            && ! $hasUploads
            // Until a draft exists, these are the files a forward brought along by itself.
            && ($draft->draftId === null || $draft->savedAttachments === []);
    }

    /**
     * Keeps what the composer's editor can write and nothing else. A stored image is known by its path, because the
     * address it was shown with expires.
     */
    public function fromEditor(string $bodyHtml): string
    {
        return $this->editor($bodyHtml, static fn (string $path): ?string => null)->getHTML();
    }

    public function forEditor(User $user, string $bodyHtml): string
    {
        return $this->editor($bodyHtml, fn (string $path): ?string => $this->images->previewUrl($user, $path))->getHTML();
    }

    /**
     * The parser fails on markup that holds no element to show, which the box around it prevents.
     *
     * @param  Closure(string): ?string  $address
     */
    private function editor(string $bodyHtml, Closure $address): Editor
    {
        return RichContentRenderer::make("<div>{$bodyHtml}</div>")
            ->mergeTags(EmailTemplateRenderService::MERGE_TAGS)
            ->customBlocks([SignatureBlock::class])
            ->getEditor()
            ->descendants(function (stdClass &$node) use ($address): void {
                if ($node->type === 'image' && filled($node->attrs->id ?? null)) {
                    $node->attrs->src = $address((string) $node->attrs->id);
                }
            });
    }

    /**
     * @throws ValidationException
     */
    public function assertSendable(ComposerDraft $draft): void
    {
        Validator::make($draft->toArray(), [
            'accountId' => ['required'],
            'subject' => ['required', 'string', 'max:'.Email::SUBJECT_MAX_LENGTH],
            ...$draft->isMassSend ? [] : [
                'to' => ['required', 'array', 'min:1'],
                'to.*' => ['email'],
                'cc.*' => ['email'],
                'bcc.*' => ['email'],
            ],
        ])->validate();

        if ($draft->isMassSend && $draft->massRecipients === []) {
            throw ValidationException::withMessages(['massRecipients' => __('filament/emails/composer.mass_send.no_recipients')]);
        }

        if ($this->isBlank($draft->bodyHtml)) {
            throw ValidationException::withMessages(['bodyHtml' => __('filament/emails/composer.validation.body_required')]);
        }
    }

    /**
     * The record the email was opened from. Its type and id come from the browser.
     */
    public function linkedRecord(User $user, ComposerDraft $draft): Company|Opportunity|People|null
    {
        $type = $draft->linkRecordType;

        if (blank($draft->linkRecordId) || ! in_array($type, [Company::class, Opportunity::class, People::class], true)) {
            return null;
        }

        return $type::query()->whereKey($draft->linkRecordId)->where('workspace_id', $user->current_workspace_id)->first();
    }

    /**
     * Whose name and company the variables in the text stand for: the linked record, or else the first person in To.
     */
    public function variablesRecord(User $user, ComposerDraft $draft): Company|Opportunity|People|null
    {
        $email = PersonRecipientFormatter::primaryEmailFromValue($draft->to[0] ?? null);
        $record = $this->linkedRecord($user, $draft)
            ?? ($email === null ? null : $this->personByEmail->first($email, (string) $user->current_workspace_id));

        return $record instanceof Company ? $record : $record?->loadMissing('company');
    }
}
