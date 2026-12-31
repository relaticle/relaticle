<?php

declare(strict_types=1);

namespace App\Domain\Onboarding\Actions;

use App\Actions\Jetstream\CreateWorkspace;
use App\Actions\User\UpdateUserName;
use App\Domain\Onboarding\Data\NewWorkspace;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\File;

final readonly class StartWorkspace
{
    public function __construct(private CreateWorkspace $create, private UpdateUserName $updateName) {}

    public function execute(User $user, NewWorkspace $input): Workspace
    {
        return DB::transaction(function () use ($user, $input): Workspace {
            $workspace = $this->create->create($user, [...$input->attributes, 'slug' => $this->handle($input)], onlyIfFirst: $input->isFirstRun);

            // The one another tab made keeps the name and the logo it has.
            if (! $workspace->wasRecentlyCreated) {
                return $workspace;
            }

            if ($input->userName !== null && $input->userName !== $user->name) {
                $this->updateName->execute($user, $input->userName);
            }

            if ($input->logo instanceof File) {
                $workspace->addMedia($input->logo->getPathname())
                    ->usingFileName(Str::ulid().'.'.$input->logo->guessExtension())
                    ->toMediaCollection(Workspace::LOGO_MEDIA_COLLECTION);
            }

            return $workspace;
        });
    }

    // Nobody typed a handle that follows the name, so nobody has to change it once another workspace took it.
    private function handle(NewWorkspace $input): ?string
    {
        $isTaken = $input->isHandleDerived && Workspace::query()->where('slug', $input->handle)->exists();

        return $isTaken ? null : $input->handle;
    }
}
