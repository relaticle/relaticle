<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Pages;

use App\Filament\Pages\Concerns\HasWorkspaceSettingsNavigation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Size;
use Relaticle\EmailIntegration\Actions\CreateEmailTemplateAction;
use Relaticle\EmailIntegration\Filament\Concerns\HasEmailFeatureFlag;
use Relaticle\EmailIntegration\Filament\Concerns\HasEmailSettingsTrail;
use Relaticle\EmailIntegration\Filament\Resources\EmailTemplateResource\Schemas\EmailTemplateForm;
use Relaticle\EmailIntegration\Models\EmailTemplate;

/**
 * @property-read Action $createTemplateAction
 */
final class EmailTemplatesPage extends Page
{
    use HasEmailFeatureFlag;
    use HasEmailSettingsTrail;
    use HasWorkspaceSettingsNavigation;

    protected string $view = 'email-integration::filament.pages.email-templates';

    protected static ?string $slug = 'workspace/email/templates';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|\BackedEnum|null $navigationIcon = 'lucide-file-text';

    public function getTitle(): string
    {
        return __('filament/pages/email-inbox.tabs.templates');
    }

    public static function getNavigationLabel(): string
    {
        return __('filament/pages/email-inbox.tabs.templates');
    }

    public function createTemplateAction(): Action
    {
        return Action::make('createTemplate')
            ->label(__('filament/resources/email-template.actions.create.label'))
            ->icon('lucide-plus')
            ->size(Size::Small)
            ->modalWidth('2xl')
            ->modalSubmitActionLabel(__('filament-actions::create.single.modal.actions.create.label'))
            ->authorize('create', EmailTemplate::class)
            ->schema(fn (Schema $schema): Schema => EmailTemplateForm::configure($schema))
            ->action(function (array $data, CreateEmailTemplateAction $createEmailTemplate): void {
                /** @var User $user */
                $user = auth()->user();

                $createEmailTemplate->execute($user, [
                    'name' => $data['name'],
                    'subject' => $data['subject'],
                    'body_html' => $data['body_html'],
                    'is_shared' => (bool) ($data['is_shared'] ?? false),
                ]);

                $this->dispatch('email-template:created');

                Notification::make()
                    ->success()
                    ->title(__('filament/emails/composer.notifications.template_created.title'))
                    ->send();
            });
    }
}
