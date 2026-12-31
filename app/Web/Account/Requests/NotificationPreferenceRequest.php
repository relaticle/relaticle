<?php

declare(strict_types=1);

namespace App\Web\Account\Requests;

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class NotificationPreferenceRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(NotificationType::class)],
            'channel' => ['required', Rule::enum(NotificationChannel::class)],
            'isOn' => ['required', 'boolean'],
        ];
    }

    public function type(): NotificationType
    {
        return NotificationType::from($this->validated('type'));
    }

    public function channel(): NotificationChannel
    {
        return NotificationChannel::from($this->validated('channel'));
    }
}
