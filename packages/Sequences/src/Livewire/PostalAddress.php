<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Contracts\Entitlements;
use App\Enums\WorkspaceCapability;
use App\Livewire\BaseLivewireComponent;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Relaticle\Sequences\Actions\SetPostalAddress;

final class PostalAddress extends BaseLivewireComponent
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Locked]
    public Workspace $workspace;

    public static function isOfferedIn(Workspace $workspace): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->hasWorkspaceCapability($workspace->getKey(), WorkspaceCapability::EmailManage)
            && resolve(Entitlements::class)->allowsSequences($workspace);
    }

    public function mount(Workspace $workspace): void
    {
        $this->workspace = $workspace;
        $this->form->fill(['postal_address' => $workspace->sequence_settings->postalAddress]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make(__('sequences::mail.address.title'))
                    ->aside()
                    ->description(__('sequences::mail.address.description'))
                    ->schema([
                        Textarea::make('postal_address')
                            ->label(__('sequences::mail.address.label'))
                            ->helperText(__('sequences::mail.address.help'))
                            ->rows(3)
                            ->autosize()
                            ->maxLength(255),
                        Actions::make([
                            Action::make('save')
                                ->label(__('workspaces.actions.save'))
                                ->action(fn () => $this->save()),
                        ])->alignEnd(),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        /** @var array{postal_address: ?string} $data */
        $data = $this->form->getState();

        resolve(SetPostalAddress::class)->execute($this->authUser(), $this->workspace, $data['postal_address']);

        $this->sendNotification();
    }

    public function render(): View
    {
        return view('sequences::livewire.postal-address');
    }
}
