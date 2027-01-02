<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Relaticle\Sequences\Models\Enrollment;

final readonly class PauseDepartedRuns
{
    public function __construct(private CurrentWorkspace $current, private CancelRunMail $cancel) {}

    public function execute(Workspace $workspace, string $memberId): void
    {
        $this->current->within($workspace, function () use ($memberId): void {
            Enrollment::query()->whereNull('ended_at')->whereRelation('run', 'state', '!=', 'pending')
                // Every run that can name the member, on any step. The locked row below decides.
                ->where(static fn (Builder $query): Builder => $query->where('owner_id', $memberId)
                    ->orWhereRaw('assignments::text like ?', ["%$memberId%"])
                    ->orWhereHas('run.version', static fn (Builder $version): Builder => $version->whereRaw('definition::text like ?', ["%$memberId%"])))
                ->eachById(function (Enrollment $enrollment) use ($memberId): void {
                    DB::transaction(function () use ($enrollment, $memberId): void {
                        $row = Enrollment::query()->whereNull('ended_at')->lockForUpdate()->find($enrollment->id);
                        $run = $row?->run()->whereIn('state', ['open', 'waiting'])->lockForUpdate()->first();
                        if (! $row || ! $run) {
                            return;
                        }
                        $row->setRelation('run', $run);
                        if ($row->owner_id !== $memberId && $row->assignee($row->remaining($row->definition())[0]) !== $memberId) {
                            return;
                        }
                        $this->cancel->execute($run);
                        $row->pauseBySystem('departed');
                    });
                });
        });
    }
}
