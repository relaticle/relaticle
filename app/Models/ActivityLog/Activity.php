<?php

declare(strict_types=1);

namespace App\Models\ActivityLog;

use App\Enums\CreationSource;
use App\Enums\CrmEntity;
use App\Models\ActivityLog\Scopes\WorkspaceScope;
use App\Models\Workspace;
use App\Support\ActivityLog\LabelledChangeLog;
use App\Support\CurrentWorkspace;
use App\Support\Impersonation\Impersonator;
use App\Support\LikePattern;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * @property string|null $workspace_id
 * @property-read CreationSource|null $source
 */
final class Activity extends SpatieActivity
{
    public const string SOURCE_PROPERTY = 'source';

    public const string EMAIL_ACCESS_LOG = 'email_access';

    public const string SIGNUP_LOG = 'signup';

    public const string REPLACED_USER_PROPERTY = 'replaced_user_id';

    /** @param  array<array-key, mixed>  $properties */
    public static function sourceFrom(array $properties): ?CreationSource
    {
        $source = $properties[self::SOURCE_PROPERTY] ?? null;

        return is_string($source) ? CreationSource::tryFrom($source) : null;
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function causerLabel(): string
    {
        $source = $this->source;

        if ($source?->namesActor() === true) {
            return $source->getLabel();
        }

        $name = $this->causer?->getAttribute('name');

        if (is_string($name) && $name !== '') {
            return $name;
        }

        return $this->causer_id === null
            ? __('workspaces.activity.system')
            : __('workspaces.activity.former_member');
    }

    /** @return array<array-key, mixed>|null */
    public function attributeChange(string $code): ?array
    {
        $changes = $this->properties?->get(LabelledChangeLog::EVENT);

        foreach (is_array($changes) ? $changes : [] as $change) {
            if (is_array($change) && ($change['code'] ?? null) === $code) {
                return $change;
            }
        }

        return null;
    }

    /** @return Attribute<CreationSource|null, never> */
    protected function source(): Attribute
    {
        return Attribute::get(fn (): ?CreationSource => self::sourceFrom($this->properties?->toArray() ?? []));
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function fromSource(Builder $query, CreationSource $source): void
    {
        $query->where('properties->'.self::SOURCE_PROPERTY, $source->value);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function changingAttribute(Builder $query, string $code): void
    {
        $query->where('event', LabelledChangeLog::EVENT)
            ->whereJsonContains('properties->'.LabelledChangeLog::EVENT, [['code' => $code]]);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function inAuditTrail(Builder $query): void
    {
        $query->where(fn (Builder $log): Builder => $log
            ->whereNull('activity_log.log_name')
            ->orWhere('activity_log.log_name', '!=', self::EMAIL_ACCESS_LOG));
    }

    /**
     * One save writes the trait's own event plus one `custom_attribute_changes` row per custom attribute that moved, all with
     * one `batch_uuid`. They fold into a single row that carries every payload: the native event when there is one, otherwise
     * the first custom-attribute row. An import counts as its own row, and the records it wrote stay out.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function onePerSave(Builder $query): void
    {
        $query
            ->select('activity_log.*')
            ->addSelect(['batch_custom_attribute_properties' => self::sameSave(DB::table('activity_log', 'sibling'))
                ->selectRaw('json_agg(sibling.properties order by sibling.id)')
                ->where('sibling.event', LabelledChangeLog::EVENT),
            ])
            ->whereNot(static fn (Builder $query): Builder => $query
                ->where('event', LabelledChangeLog::EVENT)
                ->whereNotNull('batch_uuid')
                ->whereExists(static fn (QueryBuilder $sibling): QueryBuilder => self::sameSave($sibling)
                    ->whereRaw(
                        '(case when sibling.event = ? then 1 else 0 end, sibling.id) < (1, activity_log.id)',
                        [LabelledChangeLog::EVENT],
                    )))
            ->whereNull('activity_log.properties->import_id');
    }

    /**
     * To a reader a custom attribute that moved is an update too.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ofEvent(Builder $query, string $event): void
    {
        $query->whereIn('event', $event === 'updated' ? ['updated', LabelledChangeLog::EVENT] : [$event]);
    }

    /**
     * A destroyed record survives only in its own payload, and a record whose name never moved was never written into one, so
     * both are searched.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function aboutRecordNamed(Builder $query, Workspace $workspace, string $name): void
    {
        $term = '%'.LikePattern::escape($name).'%';

        $query->where(function (Builder $rows) use ($workspace, $term): void {
            foreach (["properties ->> 'import_file'", "attribute_changes #>> '{attributes,name}'", "attribute_changes #>> '{attributes,title}'", "attribute_changes #>> '{old,name}'", "attribute_changes #>> '{old,title}'"] as $written) {
                $rows->orWhereRaw("activity_log.{$written} ilike ?", [$term]);
            }

            foreach (CrmEntity::cases() as $entity) {
                $rows->orWhere(static fn (Builder $live): Builder => $live
                    ->where('activity_log.subject_type', $entity->value)
                    ->whereIn('activity_log.subject_id', static fn (QueryBuilder $records): QueryBuilder => $records
                        ->select('id')
                        ->from($entity->table())
                        ->where('workspace_id', $workspace->getKey())
                        ->where($entity->titleColumn(), 'ilike', $term)));
            }
        });
    }

    /**
     * Rows written for one record inside one request. The batch is stamped per request, so the subject keeps the payload of one
     * record off the row of another. Only custom-attribute rows fold: one request can really create and then delete a record.
     */
    private static function sameSave(QueryBuilder $sibling): QueryBuilder
    {
        return $sibling
            ->from('activity_log', 'sibling')
            ->whereColumn('sibling.batch_uuid', 'activity_log.batch_uuid')
            ->whereColumn('sibling.workspace_id', 'activity_log.workspace_id')
            ->whereColumn('sibling.subject_type', 'activity_log.subject_type')
            ->whereColumn('sibling.subject_id', 'activity_log.subject_id');
    }

    protected static function booted(): void
    {
        self::addGlobalScope(new WorkspaceScope);

        self::creating(function (self $activity): void {
            if ($activity->workspace_id !== null || in_array($activity->log_name, [Impersonator::LOG_NAME, self::SIGNUP_LOG], true)) {
                return;
            }

            $workspaceId = self::workspaceIdFor($activity->subject);

            if ($workspaceId !== null) {
                $activity->workspace_id = $workspaceId;
            }
        });
    }

    public static function workspaceIdFor(?Model $subject): mixed
    {
        return $subject?->getAttribute('workspace_id')
            ?? $subject?->getAttribute('tenant_id')
            ?? resolve(CurrentWorkspace::class)->get()?->getKey();
    }
}
