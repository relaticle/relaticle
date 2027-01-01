<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Presenters;

use Illuminate\Database\Eloquent\Collection;
use Relaticle\EmailIntegration\Models\EmailSignature;
use Relaticle\EmailIntegration\Services\HtmlSanitizerService;

final readonly class SignatureCards
{
    public function __construct(private HtmlSanitizerService $sanitizer) {}

    /**
     * @param  Collection<int, EmailSignature>  $signatures  with their mailbox loaded
     * @return list<array{id: string, name: string, html: string, isDefault: bool, mailbox: string|null}>
     */
    public function of(Collection $signatures): array
    {
        return array_values($signatures->map(fn (EmailSignature $signature): array => [
            'id' => (string) $signature->getKey(),
            'name' => $signature->name,
            'html' => $this->sanitizer->sanitizeRichText($signature->content_html),
            'isDefault' => $signature->is_default,
            'mailbox' => $signature->connectedAccount?->email_address,
        ])->all());
    }
}
