<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CreationSource;
use App\Enums\MediaCollection;
use App\Models\Concerns\BelongsToWorkspaceCreator;
use App\Models\Concerns\HasCreator;
use App\Models\Concerns\HasWorkspace;
use App\Models\Pivots\Taskable;
use App\Models\Pivots\TaskAssignee;
use App\Models\Scopes\WorkspaceScope;
use App\Support\Media\UploadAllowlist;
use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Relaticle\ActivityLog\Concerns\InteractsWithTimeline;
use Relaticle\ActivityLog\Contracts\HasTimeline;
use Relaticle\ActivityLog\Timeline\TimelineBuilder;
use Relaticle\CustomAttributes\Models\Concerns\UsesCustomAttributes;
use Relaticle\CustomAttributes\Models\Contracts\HasCustomAttributes;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceTask;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\EloquentSortable\SortableTrait;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property CarbonImmutable|null $deleted_at
 * @property CreationSource $creation_source
 * @property string $createdBy
 */
#[ScopedBy(WorkspaceScope::class)]
#[Fillable([
    'user_id',
    'title',
    'creation_source',
])]
final class Task extends Model implements HasCustomAttributes, HasMedia, HasTimeline
{
    use BelongsToWorkspaceCreator;
    use HasCreator;

    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    use HasUlids;
    use HasWorkspace;
    use InteractsWithMedia;
    use InteractsWithTimeline;
    use LogsActivity;
    use SoftDeletes;
    use SortableTrait;
    use UsesCustomAttributes;

    /**
     * The attributes that should be cast.
     *
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'creation_source' => CreationSource::class,
        ];
    }

    /**
     * @var array{order_column_name: 'order_column', sort_when_creating: true}
     */
    public array $sortable = [
        'order_column_name' => 'order_column',
        'sort_when_creating' => true,
    ];

    /** @return Builder<self> */
    public static function actionableIds(Workspace $workspace): Builder
    {
        return self::query()->withoutGlobalScope(WorkspaceScope::class)->where('workspace_id', $workspace->getKey())->actionable()->select('id');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function actionable(Builder $query, ?User $assignee = null): void
    {
        $query->whereNotExists(static function (QueryBuilder $links) use ($assignee): void {
            $links->selectRaw('1')->from('sequence_tasks')
                ->whereColumn('sequence_tasks.task_id', 'tasks.id')
                ->whereColumn('sequence_tasks.workspace_id', 'tasks.workspace_id')
                ->where(static function (QueryBuilder $inactive) use ($assignee): void {
                    $inactive->whereNotNull('closed_at')
                        ->orWhereNotExists(static function (QueryBuilder $runs): void {
                            $runs->selectRaw('1')->from('sequence_runs')
                                ->whereColumn('sequence_runs.workspace_id', 'tasks.workspace_id')
                                ->whereColumn('sequence_runs.id', 'sequence_tasks.run_id')
                                ->whereColumn('sequence_runs.step_id', 'sequence_tasks.step_id')
                                ->where('state', 'open')
                                ->whereExists(Enrollment::query()->withoutGlobalScope(WorkspaceScope::class)
                                    ->whereColumn('sequence_enrollments.workspace_id', 'sequence_runs.workspace_id')
                                    ->whereColumn('sequence_enrollments.run_id', 'sequence_runs.id')
                                    ->whereNull('ended_at')->withLiveTarget());
                        });
                    if ($assignee instanceof User) {
                        $inactive->orWhereNotExists(static function (QueryBuilder $members) use ($assignee): void {
                            $members->selectRaw('1')->from('task_user')->whereColumn('task_id', 'tasks.id')->where('user_id', $assignee->id);
                        });
                    }
                });
        });
    }

    // Leaves out a sequence task that nobody did before its run moved on. Only the history of that run still links it.
    /** @param Builder<self> $query */
    #[Scope]
    protected function listed(Builder $query): void
    {
        $query->whereNotExists(static fn (QueryBuilder $links): QueryBuilder => $links->selectRaw('1')->from('sequence_tasks')
            ->whereColumn('sequence_tasks.task_id', 'tasks.id')
            ->whereColumn('sequence_tasks.workspace_id', 'tasks.workspace_id')
            ->where(static fn (QueryBuilder $link): QueryBuilder => $link->where('sequence_tasks.cancellation_pending', true)
                ->orWhere(static fn (QueryBuilder $open): QueryBuilder => $open->whereNull('sequence_tasks.closed_at')
                    ->whereExists(static fn (QueryBuilder $run): QueryBuilder => $run->selectRaw('1')->from('sequence_runs')
                        ->whereColumn('sequence_runs.id', 'sequence_tasks.run_id')->where('sequence_runs.state', 'paused')
                        ->where(static fn (QueryBuilder $pause): QueryBuilder => $pause->where('sequence_runs.expected_event', 'like', Run::MATCH.'%')
                            ->orWhere('sequence_runs.expected_event', 'like', Run::AWAY.'%'))))));
    }

    /** @return HasOne<SequenceTask, $this> */
    public function sequenceTask(): HasOne
    {
        return $this->hasOne(SequenceTask::class);
    }

    /**
     * @return BelongsToMany<User, $this, TaskAssignee>
     */
    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->using(TaskAssignee::class);
    }

    /**
     * @return MorphToMany<Company, $this, Taskable>
     */
    public function companies(): MorphToMany
    {
        return $this->morphedByMany(Company::class, 'taskable')->using(Taskable::class);
    }

    /**
     * @return MorphToMany<Opportunity, $this, Taskable>
     */
    public function opportunities(): MorphToMany
    {
        return $this->morphedByMany(Opportunity::class, 'taskable')->using(Taskable::class);
    }

    /**
     * @return MorphToMany<People, $this, Taskable>
     */
    public function people(): MorphToMany
    {
        return $this->morphedByMany(People::class, 'taskable')->using(Taskable::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(MediaCollection::Attachments->value)
            ->acceptsMimeTypes(UploadAllowlist::mimeTypes());
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->logExcept([
                'id', 'workspace_id', 'creator_id', 'creation_source', 'custom_attributes',
                'created_at', 'updated_at', 'deleted_at', 'order_column',
            ])
            ->useLogName('crm')
            ->setDescriptionForEvent(fn (string $eventName): string => $eventName);
    }

    public function timeline(): TimelineBuilder
    {
        return TimelineBuilder::make($this)->fromActivityLog(mergedRenderer: 'merged-activity');
    }
}
