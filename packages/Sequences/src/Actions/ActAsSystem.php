<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Enums\CreationSource;
use App\Models\Workspace;
use App\Support\CurrentSource;
use App\Support\CurrentWorkspace;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;

final readonly class ActAsSystem
{
    public function __construct(private CurrentWorkspace $current) {}

    /** @param Closure(): void $work */
    public function execute(Workspace $workspace, Closure $work): void
    {
        $this->current->within($workspace, static function () use ($workspace, $work): void {
            $default = Auth::getDefaultDriver();
            $guard = Auth::guard('web');
            $previous = $guard->hasUser() ? $guard->user() : null;
            $tenant = Filament::getTenant();
            try {
                Auth::shouldUse('web');
                // Custom attribute value keys prefer the panel tenant over the field's own workspace.
                Filament::setTenant($workspace, isQuiet: true);
                CurrentSource::during(CreationSource::SYSTEM, $work);
            } finally {
                Filament::setTenant($tenant, isQuiet: true);
                Auth::shouldUse($default);
                $previous ? $guard->setUser($previous) : $guard->forgetUser();
            }
        });
    }
}
