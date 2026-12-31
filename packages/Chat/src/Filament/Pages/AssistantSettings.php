<?php

declare(strict_types=1);

namespace Relaticle\Chat\Filament\Pages;

use App\Filament\Clusters\Settings;
use App\Models\User;
use App\Models\Workspace;
use Filament\Clusters\Cluster;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Relaticle\Chat\Actions\SetWebSearchPreference;
use Relaticle\Chat\Enums\WebSearchPreference;
use Relaticle\Chat\Http\Controllers\AssistantSettingsController;
use Relaticle\Chat\Http\Presenters\WebSearchSetting;

/**
 * @property-read Schema $form
 */
final class AssistantSettings extends Page
{
    protected string $view = 'chat::filament.pages.assistant-settings';

    protected static string $layout = 'filament.layouts.settings';

    protected static ?string $slug = 'assistant';

    protected static ?int $navigationSort = 3;

    protected static string|\BackedEnum|null $navigationIcon = 'lucide-sparkles';

    /** @var class-string<Cluster>|null */
    protected static ?string $cluster = Settings::class;

    protected static string|array $routeMiddleware = 'react.pages:'.AssistantSettingsController::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return (string) config('chat.assistant_name');
    }

    public function getTitle(): string
    {
        return __('Assistant Settings');
    }

    public function getHeading(): string
    {
        return (string) config('chat.assistant_name');
    }

    public static function getLabel(): string
    {
        return (string) config('chat.assistant_name');
    }

    public function mount(): void
    {
        $this->form->fill(['web_search' => WebSearchPreference::of($this->user())->value]);
    }

    public function form(Schema $schema): Schema
    {
        $setting = resolve(WebSearchSetting::class);

        return $schema
            ->components([
                Section::make(__('Web search'))->schema([
                    Radio::make('web_search')
                        ->label(__('When :name wants to search the web', ['name' => (string) config('chat.assistant_name')]))
                        ->options(collect(WebSearchPreference::cases())->mapWithKeys(
                            fn (WebSearchPreference $preference): array => [$preference->value => $preference->getLabel()],
                        )->all())
                        ->required()
                        ->disabled(! $setting->isOpen($this->workspace()))
                        ->helperText($setting->hint($this->workspace()))
                        ->live()
                        ->afterStateUpdated(function (): void {
                            $this->save();
                        }),
                ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        if (! resolve(WebSearchSetting::class)->isOpen($this->workspace())) {
            return;
        }

        /** @var array{web_search: string} $state */
        $state = $this->form->getState();

        resolve(SetWebSearchPreference::class)->execute($this->user(), WebSearchPreference::from($state['web_search']));

        Notification::make()->title(__('Saved'))->success()->send();
    }

    private function workspace(): Workspace
    {
        $workspace = Filament::getTenant();
        abort_unless($workspace instanceof Workspace, 404);

        return $workspace;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $user;
    }
}
