<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Models\User;
use App\Support\EmailAddress;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Relaticle\Sequences\Actions\AddSuppression;
use Relaticle\Sequences\Actions\LiftSuppression;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Queries\DeliveryQuery;

final class Suppressions extends Component
{
    public string $search = '';

    public string $address = '';

    public function add(AddSuppression $add): void
    {
        $this->resetValidation();
        $add->execute($this->user(), $this->address);
        Notification::make()->success()
            ->title(e(__('sequences::suppressions.added', ['address' => EmailAddress::canonicalize($this->address)])))->send();
        $this->reset('address', 'search');
    }

    public function lift(string $id, LiftSuppression $lift): void
    {
        if ($lift->execute($this->user(), $id)) {
            Notification::make()->success()->title(__('sequences::suppressions.lifted'))->send();
        }
    }

    public function placeholder(): View
    {
        return view('filament.app.record-overview-skeleton', ['rows' => 3]);
    }

    public function render(DeliveryQuery $delivery): View
    {
        return view('sequences::livewire.suppressions', $delivery->suppressions($this->user(), $this->search));
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant()) && $user->can('viewAny', Sequence::class), 403);

        return $user;
    }
}
