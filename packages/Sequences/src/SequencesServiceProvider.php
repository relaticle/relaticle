<?php

declare(strict_types=1);

namespace Relaticle\Sequences;

use App\Events\CustomAttributeValuesChanged;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\TaskResource;
use App\Models\Membership;
use App\Models\User;
use App\Models\Workspace;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Jetstream\Events\TeamMemberRemoved;
use Livewire\Livewire;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Events\EmailStored;
use Relaticle\EmailIntegration\Events\MeetingStored;
use Relaticle\Sequences\Actions\PauseDepartedRuns;
use Relaticle\Sequences\Actions\RevokeMemberApprovals;
use Relaticle\Sequences\Console\Commands\RunDueSequencesCommand;
use Relaticle\Sequences\Contracts\WordingAssistant;
use Relaticle\Sequences\Delivery\SequenceMail;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Listeners\CaptureMeetingListener;
use Relaticle\Sequences\Listeners\CaptureReplyListener;
use Relaticle\Sequences\Listeners\CaptureStageChangeListener;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Livewire\Suppressions;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Wording\NoWordingAssistant;

final class SequencesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LinkedMail::class, SequenceMail::class);
        $this->app->bindIf(WordingAssistant::class, NoWordingAssistant::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([RunDueSequencesCommand::class]);
        }

        Relation::morphMap(['sequence' => Sequence::class, 'sequence_enrollment' => Enrollment::class]);
        // A gateway that scans every link shares its address with real recipients, so a confirmation is limited
        // per link and never per address. Only page views are limited per address.
        RateLimiter::for('sequences-unsubscribe-view', static fn (Request $request): Limit => Limit::perMinute(120)->by((string) $request->ip()));
        RateLimiter::for('sequences-unsubscribe-confirm', static fn (Request $request): Limit => Limit::perMinute(10)
            ->by(hash('sha256', (string) $request->route('token'))));
        $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
        $departed = static function (Workspace $workspace, string $memberId): void {
            $remover = auth()->user();
            resolve(RevokeMemberApprovals::class)->execute($workspace, $memberId, $remover instanceof User ? $remover->id : null);
            resolve(PauseDepartedRuns::class)->execute($workspace, $memberId);
        };
        Event::listen(TeamMemberRemoved::class, static fn (TeamMemberRemoved $event) => $departed($event->team, $event->user->id));
        Membership::deleted(static function (Membership $membership) use ($departed): void {
            // Account deletion detaches from the user side without a TeamMemberRemoved event.
            if ($membership->pivotParent instanceof User) {
                $departed($membership->workspace()->firstOrFail(), $membership->user_id);
            }
        });
        Event::listen(EmailStored::class, CaptureReplyListener::class);
        Event::listen(MeetingStored::class, CaptureMeetingListener::class);
        Event::listen(CustomAttributeValuesChanged::class, CaptureStageChangeListener::class);
        Livewire::component('sequences.step-controls', StepControls::class);
        Livewire::component('sequences.editor', SequenceEditor::class);
        Livewire::component('sequences.enroll-records', EnrollRecords::class);
        Livewire::component('sequences.recipients', Recipients::class);
        Livewire::component('sequences.suppressions', Suppressions::class);
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            static fn (): string => Blade::render("@livewire('sequences.enroll-records')"),
            scopes: [CompanyResource::class, PeopleResource::class, OpportunityResource::class, TaskResource::class, NoteResource::class, EditSequence::class],
        );
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sequences');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'sequences');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}
