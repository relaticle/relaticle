<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Notifications;

use App\Enums\Notifications\NotificationReason;
use App\Models\Notification as NotificationRow;
use App\Models\User;
use App\Models\Workspace;
use App\Notifications\InboxNotification;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Notifications\Concerns\NamesReadableSequence;

final class ReplyReceivedNotification extends InboxNotification
{
    use NamesReadableSequence;

    public function __construct(private readonly Enrollment $enrollment, private readonly Sequence $sequence) {}

    public function workspace(): Workspace
    {
        return $this->sequence->workspace;
    }

    public function subject(): Sequence
    {
        return $this->sequence;
    }

    public function reason(): NotificationReason
    {
        return NotificationReason::System;
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return parent::shouldSend($notifiable, $channel) && Enrollment::query()->whereKey($this->enrollment->id)->withLiveTarget()->exists();
    }

    /** @return array<string, mixed> */
    public function facts(): array
    {
        return [
            ...self::runFacts($this->enrollment),
            'person' => $this->enrollment->protected_values['recipient'] ?? $this->enrollment->protected_values['target'] ?? $this->enrollment->address,
        ];
    }

    public static function present(NotificationRow $row): FilamentNotification
    {
        $look = Enrollment::stateLook('replied');
        $sequence = self::readable($row) ? $row->subject : null;
        $url = $sequence instanceof Sequence && $row->workspace instanceof Workspace
            ? EditSequence::getUrl(['sequenceId' => $sequence->id, 'tab' => 'recipients', 'enrollment' => (string) data_get($row->data, 'enrollment_id')], panel: 'app', tenant: $row->workspace)
            : self::recordUrl($row);

        return FilamentNotification::make((string) $row->getKey())
            ->icon($look['icon'])
            ->iconColor($look['color'])
            ->title(__('sequences::endings.replied', ['person' => e((string) data_get($row->data, 'person'))]))
            ->body($sequence instanceof Sequence ? e($sequence->name) : null)
            ->actions($url === null ? [] : [
                Action::make('open')->button()->label(__('sequences::endings.open'))->markAsRead()->url($url),
            ]);
    }
}
