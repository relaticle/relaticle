<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;

final class MailboxSettingsRequest extends FormRequest
{
    // The column holds no higher number.
    private const int HIGHEST_LIMIT = 2_147_483_647;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $limit = ['nullable', 'integer', 'min:1', 'max:'.self::HIGHEST_LIMIT];

        return [
            'sharing_tier' => ['required', Rule::enum(EmailPrivacyTier::class)],
            'sync_inbox' => ['required', 'boolean'],
            'sync_sent' => ['required', 'boolean'],
            'hourly_send_limit' => $limit,
            'daily_send_limit' => $limit,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'sharing_tier' => __('filament/pages/email-account-settings.sharing.label'),
            'hourly_send_limit' => __('filament/pages/email-accounts.settings.hourly_send_limit.label'),
            'daily_send_limit' => __('filament/pages/email-accounts.settings.daily_send_limit.label'),
        ];
    }

    public function sharingTier(): EmailPrivacyTier
    {
        return EmailPrivacyTier::from($this->string('sharing_tier')->toString());
    }
}
