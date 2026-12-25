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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Sequences\Enums\SequenceAccess;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Proposal;
use Relaticle\Sequences\Models\Sequence;

final class DecisionNeededNotification extends InboxNotification
{
    public const string RUNS = 'runs';

    public const string PROPOSALS = 'proposals';

    /** @var Collection<int, covariant Model>|null */
    private ?Collection $waiting = null;

    /** @param  self::RUNS|self::PROPOSALS  $kind */
    public function __construct(private readonly Sequence $sequence, private readonly string $ownerId, private readonly string $kind) {}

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
        return NotificationReason::Requested;
    }

    public function groupKey(): string
    {
        return "sequence-decision:$this->kind:{$this->sequence->id}";
    }

    // The queue may be behind the person who already decided.
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return parent::shouldSend($notifiable, $channel) && $this->waiting()->isNotEmpty();
    }

    /** @return array<string, mixed> */
    public function facts(): array
    {
        $only = $this->waiting()->count() === 1 ? $this->waiting()->sole() : null;

        return [
            'kind' => $this->kind,
            'owner_id' => $this->ownerId,
            'count' => $this->waiting()->count(),
            ...($only instanceof Enrollment
                ? ['enrollment_id' => $only->id, 'record' => $only->protected_values['target'] ?? null, 'state' => $only->progressState()]
                : []),
        ];
    }

    public static function present(NotificationRow $row): FilamentNotification
    {
        $count = (int) data_get($row->data, 'count');
        $state = data_get($row->data, 'state');
        $look = Enrollment::stateLook(match (true) {
            is_string($state) => $state,
            data_get($row->data, 'kind') === self::PROPOSALS => 'proposed',
            default => 'pending',
        });
        $url = self::url($row);

        return FilamentNotification::make((string) $row->getKey())
            ->icon($look['icon'])
            ->iconColor($look['color'])
            ->title(is_string($state)
                ? __('sequences::alerts.run', ['record' => e((string) data_get($row->data, 'record')), 'state' => Enrollment::stateLabel($state)])
                : trans_choice('sequences::alerts.'.data_get($row->data, 'kind'), $count, ['count' => $count]))
            ->body(self::readable($row) ? e($row->subject->name) : null)
            ->actions($url === null ? [] : [
                Action::make('review')->button()->label(__('sequences::alerts.review'))->url($url)->markAsRead(),
            ]);
    }

    /** @return list<string> */
    public static function presentingRelations(): array
    {
        return ['members'];
    }

    // Access can be taken away after the alert was sent, so it is read when the alert is shown.
    /** @phpstan-assert-if-true Sequence $row->subject */
    private static function readable(NotificationRow $row): bool
    {
        $user = auth()->user();

        return $row->subject instanceof Sequence && $user instanceof User && $row->subject->accessFor($user)->covers(SequenceAccess::View);
    }

    private static function url(NotificationRow $row): ?string
    {
        if (! self::readable($row) || ! $row->workspace instanceof Workspace) {
            return null;
        }
        $enrollment = data_get($row->data, 'enrollment_id');

        return EditSequence::getUrl([
            'sequenceId' => $row->subject->id,
            'tab' => 'recipients',
            ...match (true) {
                is_string($enrollment) => ['enrollment' => $enrollment],
                data_get($row->data, 'kind') === self::PROPOSALS => [],
                default => ['status' => Enrollment::DECISION, 'owner' => data_get($row->data, 'owner_id')],
            },
        ], panel: 'app', tenant: $row->workspace);
    }

    /** @return Collection<int, covariant Model> */
    private function waiting(): Collection
    {
        return $this->waiting ??= $this->kind === self::PROPOSALS
            ? Proposal::query()->where('sequence_id', $this->sequence->id)->where('state', Proposal::OPEN)
                ->whereHasMorph('target', '*', static fn (Builder $target): Builder => $target)->get(['id'])
            : Enrollment::query()->where('sequence_id', $this->sequence->id)->where('owner_id', $this->ownerId)
                ->needingDecision()->withLiveTarget()->with('run')->get();
    }
}
