<?php

declare(strict_types=1);

namespace App\Actions\Jetstream;

use App\Contracts\Billing;
use App\Models\Company;
use App\Models\Workspace;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Jetstream\Contracts\DeletesTeams;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

final readonly class DeleteWorkspace implements DeletesTeams
{
    public function __construct(private Billing $billing) {}

    public function delete(Workspace $workspace): void
    {
        $this->billing->cancelForDeletion($workspace, immediately: true);

        // Company logos carry no workspace_id, and the database cascade removes companies without model events.
        $companyMedia = Media::query()
            ->whereMorphedTo('model', Company::class)
            ->whereIn('model_id', $workspace->companies()->withTrashed()->select('id'))
            ->pluck('id');

        $workspace->purge();

        DB::afterCommit(function () use ($workspace, $companyMedia): void {
            Media::query()->where('workspace_id', $workspace->getKey())->lazyById()->each->delete();

            $companyMedia->chunk(1000)->each(
                fn (Collection $ids): mixed => Media::query()->whereKey($ids)->get()->each->delete(),
            );
        });
    }
}
