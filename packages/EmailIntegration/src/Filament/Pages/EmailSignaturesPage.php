<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Pages;

use App\Filament\Pages\Concerns\HasWorkspaceSettingsNavigation;
use App\Models\User;
use App\Models\Workspace;
use Filament\Actions\Action;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Relaticle\EmailIntegration\Actions\CreateSignatureAction;
use Relaticle\EmailIntegration\Actions\DeleteSignatureAction;
use Relaticle\EmailIntegration\Actions\UpdateSignatureAction;
use Relaticle\EmailIntegration\Filament\Concerns\HasEmailFeatureFlag;
use Relaticle\EmailIntegration\Filament\Concerns\HasEmailSettingsHeader;
use Relaticle\EmailIntegration\Http\Controllers\SignatureController;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailSignature;

/**
 * @property-read Action $createSignatureAction
 */
final class EmailSignaturesPage extends Page
{
    use HasEmailFeatureFlag;
    use HasEmailSettingsHeader;
    use HasWorkspaceSettingsNavigation;

    protected string $view = 'email-integration::filament.pages.email-signatures';

    protected static string|array $routeMiddleware = 'react.pages:'.SignatureController::class;

    protected static ?string $slug = 'workspace/email/signatures';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?int $navigationSort = 2;

    /**
     * Blank so the stock full-width header is not rendered: the page view carries its
     * own `<x-email-integration::settings-header />` inside the content column.
     */
    protected ?string $heading = '';

    protected static string|\BackedEnum|null $navigationIcon = 'lucide-square-pen';

    /**
     * @var Collection<int, EmailSignature>
     */
    public Collection $signatures;

    public function mount(): void
    {
        $this->signatures = $this->loadSignatures();
    }

    public function getTitle(): string
    {
        return __('filament/pages/email-signatures.title');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament/pages/email-signatures.title');
    }

    /**
     * @return Collection<int, EmailSignature>
     */
    private function loadSignatures(): Collection
    {
        return $this->ownedSignatures()
            ->with('connectedAccount')
            ->get();
    }

    /**
     * Signatures scoped to the current user and tenant.
     *
     * @return Builder<EmailSignature>
     */
    private function ownedSignatures(): Builder
    {
        /** @var User $user */
        $user = auth()->user();
        /** @var Workspace $workspace */
        $workspace = filament()->getTenant();

        return EmailSignature::query()->ownedBy($user, $workspace);
    }

    /**
     * @return Collection<int, ConnectedAccount>
     */
    private function activeAccounts(): Collection
    {
        return ConnectedAccount::query()
            ->where('user_id', auth()->id())
            ->where('workspace_id', filament()->getTenant()?->getKey())
            ->active()
            ->defaultFirst()
            ->get();
    }

    private function findOwnedAccount(string $id): ConnectedAccount
    {
        /** @var ConnectedAccount */
        return ConnectedAccount::query()
            ->whereKey($id)
            ->where('user_id', auth()->id())
            ->where('workspace_id', filament()->getTenant()?->getKey())
            ->firstOrFail();
    }

    /**
     * @return array<int, Action>
     */
    public function settingsHeaderActions(): array
    {
        return [$this->createSignatureAction];
    }

    public function createSignatureAction(): Action
    {
        return Action::make('createSignature')
            ->label(__('filament/pages/email-signatures.actions.create'))
            ->icon('lucide-plus')
            ->size(Size::Small)
            ->schema([
                Select::make('connected_account_id')
                    ->label(__('filament/pages/email-signatures.fields.connected_account'))
                    ->options(fn (): array => $this->activeAccounts()
                        ->mapWithKeys(fn (ConnectedAccount $account): array => [
                            $account->getKey() => $account->label,
                        ])
                        ->all()
                    )
                    ->default(fn (): ?string => $this->activeAccounts()->first()?->getKey())
                    ->required(),

                TextInput::make('name')
                    ->label(__('filament/pages/email-signatures.fields.name'))
                    ->required()
                    ->maxLength(EmailSignature::NAME_MAX_LENGTH),

                RichEditor::make('content_html')
                    ->label(__('filament/pages/email-signatures.fields.content'))
                    ->required()
                    ->toolbarButtons(['bold', 'italic', 'underline', 'link']),

                Toggle::make('is_default')
                    ->label(__('filament/pages/email-signatures.fields.is_default')),
            ])
            ->action(function (array $data, CreateSignatureAction $createSignatureAction): void {
                $account = $this->findOwnedAccount($data['connected_account_id']);

                $createSignatureAction->execute($account, [
                    'name' => $data['name'],
                    'content_html' => $data['content_html'],
                    'is_default' => (bool) ($data['is_default'] ?? false),
                ]);

                $this->signatures = $this->loadSignatures();

                Notification::make()
                    ->title(__('filament/pages/email-signatures.notifications.created'))
                    ->success()
                    ->send();
            });
    }

    public function editSignatureAction(): Action
    {
        return Action::make('editSignature')
            ->label(__('filament/pages/email-signatures.actions.edit'))
            ->icon('lucide-square-pen')
            ->color('gray')
            ->size(Size::Small)
            ->fillForm(function (array $arguments): array {
                $signature = $this->ownedSignatures()->whereKey($arguments['signature_id'])->first();

                return [
                    'name' => $signature->name ?? '',
                    'content_html' => $signature->content_html ?? '',
                    'is_default' => $signature->is_default ?? false,
                ];
            })
            ->schema([
                TextInput::make('name')
                    ->label(__('filament/pages/email-signatures.fields.name'))
                    ->required()
                    ->maxLength(EmailSignature::NAME_MAX_LENGTH),

                RichEditor::make('content_html')
                    ->label(__('filament/pages/email-signatures.fields.content'))
                    ->required()
                    ->toolbarButtons(['bold', 'italic', 'underline', 'link']),

                Toggle::make('is_default')
                    ->label(__('filament/pages/email-signatures.fields.is_default')),
            ])
            ->action(function (array $arguments, array $data, UpdateSignatureAction $updateSignatureAction): void {
                $signature = $this->ownedSignatures()->whereKey($arguments['signature_id'])->first();

                if ($signature === null) {
                    return;
                }

                $updateSignatureAction->execute($signature, [
                    'name' => $data['name'],
                    'content_html' => $data['content_html'],
                    'is_default' => (bool) ($data['is_default'] ?? false),
                ]);

                $this->signatures = $this->loadSignatures();

                Notification::make()
                    ->title(__('filament/pages/email-signatures.notifications.updated'))
                    ->success()
                    ->send();
            });
    }

    public function deleteSignatureAction(): Action
    {
        return Action::make('deleteSignature')
            ->label(__('filament/pages/email-signatures.actions.delete'))
            ->icon('lucide-trash')
            ->color('danger')
            ->size(Size::Small)
            ->requiresConfirmation()
            ->action(function (array $arguments, DeleteSignatureAction $deleteSignatureAction): void {
                $signature = $this->ownedSignatures()->whereKey($arguments['signature_id'])->first();

                if ($signature === null) {
                    return;
                }

                $deleteSignatureAction->execute($signature);

                $this->signatures = $this->loadSignatures();

                Notification::make()
                    ->title(__('filament/pages/email-signatures.notifications.deleted'))
                    ->success()
                    ->send();
            });
    }
}
