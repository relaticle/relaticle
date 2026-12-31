<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Relaticle\EmailIntegration\Data\NewAddresses;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

/**
 * Addresses and domains to hide, in one mailbox or in the whole workspace.
 */
final class HiddenAddressesRequest extends FormRequest
{
    private const int MOST_AT_ONCE = 500;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'emails' => ['required_without:domains', 'array', 'max:'.self::MOST_AT_ONCE],
            'emails.*' => ['string', 'max:255', 'email'],
            'domains' => ['array', 'max:'.self::MOST_AT_ONCE],
            'domains.*' => ['string', 'max:255', $this->isDomain(...)],
            'include_subdomains' => ['boolean'],
        ];
    }

    /**
     * Several can be typed at once, so the answer names the one that is wrong.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = ['emails' => __('filament/pages/email-privacy-settings.visibility.emails_label'), 'domains' => __('filament/pages/email-privacy-settings.visibility.domains_label')];

        foreach ($this->typed('emails') as $place => $email) {
            $attributes["emails.{$place}"] = "\"{$email}\"";
        }

        return $attributes;
    }

    public function addresses(): NewAddresses
    {
        return new NewAddresses(
            $this->typed('emails'),
            array_map(resolve(EmailVisibilityService::class)->normalizeDomainInput(...), $this->typed('domains')),
            $this->boolean('include_subdomains'),
        );
    }

    /**
     * @return array<int, string>
     */
    private function typed(string $kind): array
    {
        $typed = $this->input($kind);

        return is_array($typed) ? array_filter($typed, is_string(...)) : [];
    }

    private function isDomain(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || resolve(EmailVisibilityService::class)->normalizeDomainInput($value) === null) {
            $fail(__('filament/pages/email-privacy-settings.visibility.invalid_domain', ['domain' => is_string($value) ? $value : '']));
        }
    }
}
