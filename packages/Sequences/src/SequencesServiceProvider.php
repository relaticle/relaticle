<?php

declare(strict_types=1);

namespace Relaticle\Sequences;

use App\Contracts\Inbox\RequestSource;
use App\Events\CustomAttributeValuesChanged;
use App\Events\RecordsCreated;
use App\Filament\Resources\CompanyResource;
use App\Filament\Resources\NoteResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\PeopleResource;
use App\Filament\Resources\TaskResource;
use App\Models\Company;
use App\Models\Membership;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Jetstream\Events\TeamMemberRemoved;
use Livewire\Livewire;
use Relaticle\EmailIntegration\Contracts\LinkedMail;
use Relaticle\EmailIntegration\Events\EmailSent;
use Relaticle\EmailIntegration\Events\EmailStored;
use Relaticle\EmailIntegration\Events\MeetingStored;
use Relaticle\Sequences\Actions\NotifyRunOwner;
use Relaticle\Sequences\Actions\PauseDepartedRuns;
use Relaticle\Sequences\Actions\RevokeMemberApprovals;
use Relaticle\Sequences\Actions\WithdrawAutomaticStart;
use Relaticle\Sequences\Actions\WithdrawLostAutomaticStart;
use Relaticle\Sequences\Console\Commands\RunDueSequencesCommand;
use Relaticle\Sequences\Delivery\SequenceMail;
use Relaticle\Sequences\Execution\Models\Run;
use Relaticle\Sequences\Filament\Pages\EditSequence;
use Relaticle\Sequences\Filament\Pages\Sequences;
use Relaticle\Sequences\Filament\Widgets\WeeklyStartsChart;
use Relaticle\Sequences\Inbox\MailboxRequestSource;
use Relaticle\Sequences\Listeners\CaptureEntryListener;
use Relaticle\Sequences\Listeners\CaptureMeetingListener;
use Relaticle\Sequences\Listeners\CaptureReplyListener;
use Relaticle\Sequences\Listeners\CaptureSentListener;
use Relaticle\Sequences\Listeners\CaptureStageChangeListener;
use Relaticle\Sequences\Livewire\EnrollRecords;
use Relaticle\Sequences\Livewire\ExportRuns;
use Relaticle\Sequences\Livewire\MessageEditor;
use Relaticle\Sequences\Livewire\PostalAddress;
use Relaticle\Sequences\Livewire\Recipients;
use Relaticle\Sequences\Livewire\SequenceEditor;
use Relaticle\Sequences\Livewire\Sharing;
use Relaticle\Sequences\Livewire\StepControls;
use Relaticle\Sequences\Livewire\Suppressions;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\TriggerSwitch;

final class SequencesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LinkedMail::class, SequenceMail::class);
        $this->app->tag([MailboxRequestSource::class], RequestSource::class);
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
            resolve(WithdrawAutomaticStart::class)->execute($workspace->id, $memberId);
            resolve(PauseDepartedRuns::class)->execute($workspace, $memberId);
        };
        Event::listen(TeamMemberRemoved::class, static fn (TeamMemberRemoved $event) => $departed($event->team, $event->user->id));
        Membership::deleted(static function (Membership $membership) use ($departed): void {
            // Account deletion detaches from the user side without a TeamMemberRemoved event.
            if ($membership->pivotParent instanceof User) {
                $departed($membership->workspace()->firstOrFail(), $membership->user_id);
            }
        });
        Membership::updated(static function (Membership $membership): void {
            if ($membership->wasChanged('role')) {
                resolve(WithdrawLostAutomaticStart::class)->execute($membership->workspace()->firstOrFail(), $membership->user_id);
            }
        });
        Event::listen(EmailStored::class, CaptureReplyListener::class);
        Event::listen([EmailStored::class, EmailSent::class], CaptureSentListener::class);
        Event::listen(MeetingStored::class, CaptureMeetingListener::class);
        Event::listen(CustomAttributeValuesChanged::class, CaptureStageChangeListener::class);
        Event::listen([CustomAttributeValuesChanged::class, RecordsCreated::class], CaptureEntryListener::class);
        foreach ([Company::class, People::class, Opportunity::class] as $record) {
            // Booting the model first puts this hook after the one that stores custom attributes: the final save boundary.
            new $record;
            $record::saved(static fn (Model $saved) => resolve(CaptureEntryListener::class)->recordSaved($saved));
        }
        // The capture lookup is remembered for one request or job, so a switch made in it has to be seen at once.
        foreach ([TriggerSwitch::class, Sequence::class] as $switching) {
            $switching::saved(static fn () => resolve(CaptureEntryListener::class)->forget());
        }
        Run::updated(static fn (Run $run) => resolve(NotifyRunOwner::class)->execute($run));
        $this->registerComponents();
        $this->registerPanelViews();
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sequences');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'sequences');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }

    private function registerComponents(): void
    {
        Livewire::component('sequences.step-controls', StepControls::class);
        Livewire::component('sequences.editor', SequenceEditor::class);
        Livewire::component('sequences.enroll-records', EnrollRecords::class);
        Livewire::component('sequences.recipients', Recipients::class);
        Livewire::component('sequences.message-editor', MessageEditor::class);
        Livewire::component('sequences.sharing', Sharing::class);
        Livewire::component('sequences.export-runs', ExportRuns::class);
        Livewire::component('sequences.weekly-starts-chart', WeeklyStartsChart::class);
        Livewire::component('sequences.suppressions', Suppressions::class);
        Livewire::component('sequences.postal-address', PostalAddress::class);
    }

    private function registerPanelViews(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            static fn (): string => Blade::render("@livewire('sequences.enroll-records')"),
            scopes: $enrolling = [CompanyResource::class, PeopleResource::class, OpportunityResource::class, TaskResource::class, NoteResource::class, EditSequence::class],
        );
        FilamentView::registerRenderHook(
            PanelsRenderHook::BODY_END,
            static fn (): View => view('sequences::components.connection-toast'),
            scopes: [...$enrolling, Sequences::class],
        );
    }
}
