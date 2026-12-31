<?php

declare(strict_types=1);

namespace App\Web\Notes\Presenters;

use App\Domain\Notes\Queries\NotePeriodsQuery;
use App\Domain\Records\Data\OpenedTable;
use App\Domain\Records\Queries\RecordTableQuery;
use App\Domain\Records\Support\RecordTable;
use App\Enums\CreatedPeriod;
use App\Enums\CrmEntity;
use App\Enums\CustomAttributes\NoteField;
use App\Models\CustomAttribute;
use App\Models\Note;
use App\Models\User;
use App\Models\Workspace;
use App\Support\CanonicalRecordUrl;
use App\Support\CustomAttributes\WorkspaceCustomAttributes;
use App\Support\PageLinks;
use App\Support\PlainText;
use App\Web\Records\Presenters\RecordCells;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * Notes as cards, the newest first and grouped by when they were created.
 */
final readonly class NoteCards
{
    /** More than the four lines of a card hold. */
    private const int SHOWN_TEXT = 500;

    public function __construct(
        private RecordTable $table,
        private RecordTableQuery $records,
        private NotePeriodsQuery $periods,
        private WorkspaceCustomAttributes $attributes,
        private RecordCells $cells,
        private CanonicalRecordUrl $urls,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function of(User $user, Workspace $workspace, OpenedTable $opened, int $page): array
    {
        $asked = $this->table->rows(CrmEntity::Note, $user, $workspace, $opened, $page);
        $found = $this->records->paginate(CrmEntity::Note, $user, $workspace, $asked);
        $now = Date::now($asked->zone->name);
        $body = $this->attributes->forEntity($workspace, CrmEntity::Note->value)
            ->first(static fn (CustomAttribute $attribute): bool => $attribute->active && $attribute->code === NoteField::BODY->value);

        return [
            'data' => $found->getCollection()->whereInstanceOf(Note::class)->map(fn (Note $note): array => $this->card($note, $workspace, $body, $now))->values()->all(),
            'counts' => $this->periods->counts($user, $workspace, $asked),
            ...PageLinks::of($found),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function card(Note $note, Workspace $workspace, ?CustomAttribute $body, CarbonImmutable $now): array
    {
        $linked = $this->cells->related($note, [CrmEntity::People, CrmEntity::Company, CrmEntity::Opportunity]);
        $text = $body instanceof CustomAttribute ? $note->getCustomAttributeValue($body) : null;
        $creator = $note->isSystemCreated() ? null : $note->creator;

        return [
            'id' => $note->getKey(),
            'url' => $this->urls->buildOrFail(CrmEntity::Note, (string) $note->getKey(), $workspace),
            'title' => $note->title,
            'text' => is_string($text) ? Str::limit(PlainText::fromHtml($text), self::SHOWN_TEXT) : '',
            'deleted' => $note->trashed(),
            'record' => $linked[0] ?? null,
            'more' => max(count($linked) - 1, 0),
            'creator' => ['name' => $note->created_by, 'image' => $creator instanceof User ? $creator->getFilamentAvatarUrl() : null],
            'created' => $this->created($note->created_at?->setTimezone($now->getTimezone())),
            'period' => $note->created_at === null ? CreatedPeriod::Earlier : CreatedPeriod::of($note->created_at, $now),
        ];
    }

    /**
     * @return array{at: ?string, text: string, phone: string}
     */
    private function created(?CarbonImmutable $at): array
    {
        return [
            'at' => $at?->toIso8601String(),
            'text' => match (true) {
                ! $at instanceof CarbonImmutable => '',
                $at->isToday() => __('filament/resources/note.cards.today'),
                $at->isYesterday() => __('filament/resources/note.cards.yesterday'),
                default => $at->isoFormat('LL'),
            },
            'phone' => $at?->isoFormat($at->isCurrentYear() ? __('formats.iso.date_without_year') : 'll') ?? '',
        ];
    }
}
