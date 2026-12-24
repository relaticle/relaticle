<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Relaticle\Sequences\Models\Sequence;

final class EditSequence extends Page
{
    protected static ?string $slug = 'sequences/{sequenceId}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'sequences::filament.pages.edit-sequence';

    #[Locked]
    public string $sequenceId;

    #[Locked]
    public string $name;

    #[Locked]
    public string $libraryUrl;

    #[Locked]
    public ?string $enrollment = null;

    #[Locked]
    public string $tab = 'steps';

    public static function canAccess(): bool
    {
        return Sequences::canAccess();
    }

    public function mount(string $sequenceId): void
    {
        abort_if(Sequences::needsSubscription(), new RedirectResponse(Sequences::getUrl()));
        $sequence = Sequence::query()->findOrFail($sequenceId);
        $this->authorize('update', $sequence);
        $this->sequenceId = $sequenceId;
        $this->enrollment = request()->string('enrollment')->toString() ?: null;
        $this->tab = request()->string('tab')->toString() ?: (request()->hasAny(['status', 'outcome', 'owner']) ? 'recipients' : 'steps');
        $this->name = $sequence->name;
        $this->libraryUrl = Sequences::getUrl(request()->only(['search', 'author', 'sort', 'direction', 'display', 'page']));
    }

    protected function setUpErrorNotifications(): void
    {
        $this->registerErrorNotification(__('sequences::editor.failed'));
    }

    #[On('ai-write-completed')]
    public function refreshName(): void
    {
        $this->name = Sequence::query()->findOrFail($this->sequenceId)->name;
        $this->js('document.title = '.Js::from($this->name.' - '.config()->string('app.name')));
    }

    public function getTitle(): string
    {
        return $this->name;
    }

    public function getHeadingStart(): Htmlable
    {
        return new HtmlString(view('filament.app.record-breadcrumb', [
            'url' => $this->libraryUrl,
            'icon' => Sequences::getNavigationIcon(),
            'label' => Sequences::getNavigationLabel(),
        ])->render());
    }
}
